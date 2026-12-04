<?php

namespace Tests\Feature;

use App\Http\Middleware\BootstrapShowcase;
use App\Services\Demo\CompanyShowcase;
use App\Services\Demo\TemporaryShowcaseBootstrap;
use App\Tenancy\CompanyContext;
use App\Tenancy\CompanyOnboarding;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutomaticDemoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_automatic_setup_is_once_only_and_never_resets_demo_password_changes(): void
    {
        $before=app(CompanyContext::class)->forCompany(1,fn()=>DB::table('users')->pluck('user_password','user_id')->all());
        $setup=app(TemporaryShowcaseBootstrap::class);
        $this->assertSame('pending',$setup->state());
        $this->assertSame('ready',$setup->install());
        $company=DB::table('companies')->where('code',TemporaryShowcaseBootstrap::CODE)->first();
        $hashes=(new \ReflectionClass(TemporaryShowcaseBootstrap::class))->getConstant('HASHES');
        app(CompanyContext::class)->forCompany($company->id,function()use($hashes){
            $this->assertSame(3,DB::table('projects')->count());
            $this->assertSame(11,DB::table('users')->count());
            foreach($hashes as $username=>$hash){
                $this->assertSame($hash,DB::table('users')->where('user_lname',$username)->value('user_password'));
                $this->assertSame('bcrypt',password_get_info($hash)['algoName']);
            }
            $this->assertFalse(DB::table('users')->where('is_platform_admin',true)->exists());
            DB::table('users')->where('user_lname','admin')->update(['user_password'=>'changed-by-demo-owner']);
        });
        $this->assertSame('ready',$setup->install());
        // Clearing caches or deploying again must not reset owner changes either.
        Cache::forget('temporary-showcase:'.TemporaryShowcaseBootstrap::RELEASE);
        $this->assertSame('ready',$setup->install());
        app(CompanyContext::class)->forCompany($company->id,function(){
            $this->assertSame(3,DB::table('projects')->count());
            $this->assertSame('changed-by-demo-owner',DB::table('users')->where('user_lname','admin')->value('user_password'));
        });
        $this->assertSame($before,app(CompanyContext::class)->forCompany(1,fn()=>DB::table('users')->pluck('user_password','user_id')->all()));
    }

    public function test_existing_company_with_the_code_is_never_modified_or_treated_as_our_demo(): void
    {
        $admin=app(CompanyOnboarding::class)->create(['company_code'=>TemporaryShowcaseBootstrap::CODE,'company_name'=>'Existing independent company',
            'username'=>'owner','name'=>'Owner','email'=>'independent-owner@example.invalid','password'=>'Owner-Password-9284']);
        $password=$admin->user_password;
        $this->assertSame('existing',app(TemporaryShowcaseBootstrap::class)->install());
        app(CompanyContext::class)->forCompany($admin->company_id,function()use($password){
            $this->assertSame(0,DB::table('projects')->count());
            $this->assertSame(1,DB::table('users')->count());
            $this->assertSame($password,DB::table('users')->value('user_password'));
        });
    }

    public function test_concurrent_lease_prevents_another_request_from_creating_the_same_dataset(): void
    {
        $lease=Cache::lock('temporary-showcase:'.TemporaryShowcaseBootstrap::RELEASE.':lock',180);
        $this->assertTrue($lease->get());
        try{
            $this->assertSame('preparing',app(TemporaryShowcaseBootstrap::class)->install());
            $this->assertFalse(DB::table('companies')->where('code',TemporaryShowcaseBootstrap::CODE)->exists());
        }finally{$lease->release();}
    }

    public function test_failure_rolls_back_new_workspace_without_touching_existing_companies(): void
    {
        $companies=DB::table('companies')->count();
        $fake=\Mockery::mock(CompanyShowcase::class);
        $fake->shouldReceive('create')->once()->andReturnUsing(function($code){
            app(CompanyOnboarding::class)->create(['company_code'=>$code,'company_name'=>'Partial demo',
                'username'=>'admin','name'=>'Demo Admin','email'=>'partial-demo@example.invalid','password'=>'Sample-Password-9284']);
            throw new \RuntimeException('Simulated interruption with no exposed operational detail');
        });
        app()->instance(CompanyShowcase::class,$fake);
        $this->assertSame('unavailable',app(TemporaryShowcaseBootstrap::class)->install());
        $this->assertSame($companies,DB::table('companies')->count());
        $this->assertFalse(DB::table('companies')->where('code',TemporaryShowcaseBootstrap::CODE)->exists());
    }

    public function test_only_the_owner_demo_credential_can_use_the_login_fallback(): void
    {
        $password='Temporary-Test-Credential-9284';
        $setup=new class($password) extends TemporaryShowcaseBootstrap {
            private string $testVerifier;
            public function __construct(string $password) { $this->testVerifier=password_hash($password,PASSWORD_BCRYPT,['cost'=>4]); }
            protected function verifiers(): array { return ['admin'=>$this->testVerifier]+parent::verifiers(); }
        };
        foreach([
            ['https://unrelated.example/','STPDEMO','admin',$password],
            ['https://sitetrack.pro/','AASHISH','admin',$password],
            ['https://sitetrack.pro/','STPDEMO','md',$password],
            ['https://sitetrack.pro/','STPDEMO','admin','wrong-password'],
        ] as [$url,$code,$username,$candidate]){
            $setup->installForOwnerLogin(Request::create($url,'POST',['company_code'=>$code,'user_lname'=>$username,'user_password'=>$candidate]));
            $this->assertFalse(DB::table('companies')->where('code',TemporaryShowcaseBootstrap::CODE)->exists());
        }
        $request=Request::create('https://sitetrack.pro/','POST',['company_code'=>'STPDEMO','user_lname'=>'admin','user_password'=>$password]);
        $setup->installForOwnerLogin($request);
        $this->assertSame('ready',$setup->state());
        $company=DB::table('companies')->where('code','STPDEMO')->first();
        app(CompanyContext::class)->forCompany($company->id,function()use($password){
            $this->assertSame(3,DB::table('projects')->count());
            $this->assertTrue(\Illuminate\Support\Facades\Hash::check($password,DB::table('users')->where('user_lname','admin')->value('user_password')));
        });
        $setup->installForOwnerLogin($request);
        $this->assertSame(1,DB::table('companies')->where('code','STPDEMO')->count());
    }

    public function test_only_the_production_homepage_get_can_trigger_the_bootstrap(): void
    {
        $this->assertTrue(BootstrapShowcase::eligible(Request::create('https://sitetrack.pro/','GET'),'production',false));
        foreach([
            ['https://sitetrack.pro/','POST','production',false],['https://sitetrack.pro/','HEAD','production',false],
            ['https://sitetrack.pro/user/projects','GET','production',false],['https://unrelated.example/','GET','production',false],
            ['https://sitetrack.pro/','GET','testing',false],['https://sitetrack.pro/','GET','local',false],
            ['https://sitetrack.pro/','GET','production',true],
        ] as [$url,$method,$environment,$console]){
            $this->assertFalse(BootstrapShowcase::eligible(Request::create($url,$method),$environment,$console));
        }
    }
}
