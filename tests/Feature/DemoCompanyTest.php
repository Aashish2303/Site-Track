<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Demo\CompanyShowcase;
use App\Services\SiteReportService;
use App\Tenancy\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DemoCompanyTest extends TestCase
{
    use DatabaseTransactions;

    private function createDemo(): array
    {
        return app(CompanyShowcase::class)->create('DEMO'.strtoupper(Str::random(9)), CarbonImmutable::parse('2026-12-04'));
    }

    public function test_demo_is_an_isolated_three_site_workspace_with_working_accounts_and_existing_pages(): void
    {
        $context=app(CompanyContext::class);
        $before=$context->forCompany(1,fn()=>[DB::table('projects')->count(),DB::table('users')->count(),DB::table('stocks')->sum('stock_qty')]);
        $demo=$this->createDemo();
        $this->assertSame(3,$demo['counts']['projects']);
        $this->assertGreaterThan(2000,array_sum($demo['counts']));
        $this->assertSame($before,$context->forCompany(1,fn()=>[DB::table('projects')->count(),DB::table('users')->count(),DB::table('stocks')->sum('stock_qty')]));
        $admin=$context->forCompany($demo['company_id'],function()use($demo){
            foreach($demo['accounts'] as $account){
                $user=User::where('user_lname',$account['username'])->firstOrFail();
                $this->assertTrue(Hash::check($account['password'],$user->user_password));
                $this->assertSame('', $user->user_vpassword);
                $this->assertFalse((bool)$user->is_platform_admin);
            }
            return User::where('user_lname','admin')->firstOrFail();
        });
        $this->actingAs($admin);
        foreach(['/user/dashboard','/user/projects','/user/vendors','/user/users','/user/company','/user/vendor_ledger','/user/subcontractor_ledger'] as $url){$response=$this->get($url);$this->assertSame(200,$response->status(),$url.' -> '.$response->headers->get('Location'));}
        $site=DB::table('projects')->where('company_id',$demo['company_id'])->first();
        $this->withSession(['workspace_project_id'=>$site->project_id]);
        foreach(['/user/workspace','/user/orders','/user/daily_works','/user/daily_progress','/user/labour_trackers','/user/indents','/user/issues','/user/site-materials','/user/reports'] as $url){$response=$this->get($url);$this->assertSame(200,$response->status(),$url.' -> '.$response->headers->get('Location'));}
    }

    public function test_demo_quantities_costs_and_balances_reconcile(): void
    {
        $demo=$this->createDemo();
        app(CompanyContext::class)->forCompany($demo['company_id'],function(){
            foreach(DB::table('project_boqs')->get() as $boq){
                $reported=(float)DB::table('daily_progress')->where('dprogress_boq',$boq->pboq_id)->sum('dprogress_qty');
                $this->assertLessThanOrEqual((float)$boq->pboq_qty+.0001,$reported);
                $this->assertEqualsWithDelta((float)$boq->pboq_qty*(float)$boq->pboq_rate,(float)$boq->pboq_amount,.01);
            }
            foreach(DB::table('orders')->get() as $order){
                $delivered=(float)DB::table('order_delivery')->where('odelivery_order',$order->order_id)->sum('odelivery_qty');
                $this->assertLessThanOrEqual((float)$order->order_qty+.0001,$delivered);
            }
            foreach(DB::table('stocks')->get() as $stock){
                $received=(float)DB::table('order_delivery as d')->join('orders as o','o.order_id','=','d.odelivery_order')->where('o.order_material',$stock->stock_material)->sum('d.odelivery_qty');
                $allocated=(float)DB::table('assign_materials')->where('amaterial_material',$stock->stock_material)->sum('amaterial_qty');
                $returned=(float)DB::table('return_materials')->where('rmaterial_material',$stock->stock_material)->sum('rmaterial_qty');
                $this->assertEqualsWithDelta($received-$allocated+$returned,(float)$stock->stock_qty,.001);
                $this->assertGreaterThanOrEqual(0,(float)$stock->stock_qty);
            }
            foreach(DB::table('labour_trackers')->get() as $tracker){
                $sum=(float)DB::table('labour_workers')->where('lworker_tracker',$tracker->ltracker_id)->sum('lworker_total');
                $this->assertEqualsWithDelta($sum,(float)$tracker->ltracker_total,.01);
                $this->assertSame('9',(string)$tracker->ltracker_thours);
            }
            $ids=DB::table('projects')->pluck('project_id')->all();
            foreach(app(SiteReportService::class)->materials($ids,'2026-11-01','2026-12-04') as $row){$this->assertGreaterThanOrEqual(-.001,$row['closing']);}
            foreach(app(SiteReportService::class)->labour($ids,'2026-11-01','2026-12-04') as $row){$this->assertGreaterThanOrEqual(-.01,$row['balance']);}
            $this->assertFalse(DB::table('vendor_ledger')->where('vledger_project',0)->exists());
        });
    }

    public function test_repeat_demo_creation_refuses_to_overwrite_the_existing_company(): void
    {
        $demo=$this->createDemo();
        $companies=DB::table('companies')->count();
        try{app(CompanyShowcase::class)->create($demo['company_code'],CarbonImmutable::parse('2026-12-04'));$this->fail('An existing company must never be overwritten.');}
        catch(ValidationException $e){$this->assertArrayHasKey('company_code',$e->errors());}
        $this->assertSame($companies,DB::table('companies')->count());
        app(CompanyContext::class)->forCompany($demo['company_id'],function()use($demo){$this->assertSame($demo['counts']['daily_works'],DB::table('daily_works')->count());});
    }
}
