<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Tenancy\CompanyContext;
use App\Tenancy\CompanyOnboarding;
use App\Tenancy\CompanyTables;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CompanyTenancyTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private User $other;
    private array $otherIds=[];
    private array $firstIds=[];
    private string $password='Test-Company-Password-764';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app(CompanyContext::class)->ready(), 'Run the company workspace migration on an isolated test database.');
        $this->owner=User::where('company_id',1)->where('user_role',1)->firstOrFail();
        $this->other=app(CompanyOnboarding::class)->create($this->signupData('BUILDB'.strtoupper(Str::random(7))));
        // Copy fixture shapes only inside the isolated transaction. No production database is used.
        foreach (CompanyTables::KEYS as $table=>$key) {
            if (in_array($table,['users','roles','role_permissions','settings','company_events'])) { continue; }
            $row=DB::table($table)->where('company_id',1)->first();
            if (!$row) { continue; }
            $this->firstIds[$table]=$row->$key;
            $copy=(array)$row; unset($copy[$key]); $copy['company_id']=$this->other->company_id;
            if (isset($copy['submission_key'])) { $copy['submission_key']=(string)Str::uuid(); }
            if ($table==='progress_reviews') { continue; }
            $this->otherIds[$table]=DB::table($table)->insertGetId($copy,$key);
        }
        $this->otherIds['users']=$this->other->user_id;
        $this->otherIds['roles']=$this->other->user_role;
        foreach ($this->otherIds as $table=>$id) {
            foreach (CompanyTables::REFERENCES[$table] ?? [] as $column=>$target) {
                if (isset($this->otherIds[$target])) { DB::table($table)->where(CompanyTables::KEYS[$table],$id)->update([$column=>$this->otherIds[$target]]); }
            }
        }
        foreach (['progress_events'=>['progress_id'=>$this->otherIds['daily_progress'],'actor_id'=>$this->other->user_id,'action'=>'submitted','revision'=>1,'after_data'=>'{}','created_at'=>now()],
            'progress_photos'=>['progress_id'=>$this->otherIds['daily_progress'],'path'=>'companies/'.$this->other->company_id.'/test.jpg','mime'=>'image/jpeg','uploaded_by'=>$this->other->user_id,'uploaded_at'=>now()],
            'site_material_usage'=>['project_id'=>$this->otherIds['projects'],'material_id'=>$this->otherIds['materials'],'unit_id'=>$this->otherIds['units'],'used_on'=>'2026-12-04','quantity'=>1,'submission_key'=>(string)Str::uuid(),'created_by'=>$this->other->user_id,'created_at'=>now()],
            'labour_payments'=>['project_id'=>$this->otherIds['projects'],'subcontractor_id'=>$this->otherIds['subcontractors'],'category_id'=>$this->otherIds['category'],'paid_on'=>'2026-12-04','type'=>'payment','amount'=>100,'reference'=>'Company B private payment','submission_key'=>(string)Str::uuid(),'created_by'=>$this->other->user_id,'created_at'=>now()]] as $table=>$values) {
            $this->otherIds[$table]=DB::table($table)->insertGetId($values+['company_id'=>$this->other->company_id]);
        }
        DB::table('progress_reviews')->insert(['progress_id'=>$this->otherIds['daily_progress'],'state'=>'pending','revision'=>1,'company_id'=>$this->other->company_id]);
        $this->otherIds['progress_reviews']=$this->otherIds['daily_progress'];
    }

    private function signupData(string $code): array
    {
        return ['company_name'=>'Independent Builders','company_code'=>$code,'name'=>'Company Owner','username'=>'admin',
            'email'=>strtolower($code).'@example.test','phone'=>'','password'=>$this->password,'password_confirmation'=>$this->password];
    }

    public function test_each_company_owned_table_filters_raw_and_model_queries_even_with_or_conditions(): void
    {
        app(CompanyContext::class)->forCompany(1,function () {
            foreach (CompanyTables::KEYS as $table=>$key) {
                $query=DB::table($table)->where('company_id',999999)->orWhere('company_id',$this->other->company_id);
                $this->assertSame(0,$query->count(),$table.' leaked another company');
                $this->assertFalse(DB::table($table)->where('company_id',$this->other->company_id)->exists(),$table);
            }
            $this->assertNull(Project::withoutGlobalScopes()->find($this->otherIds['projects']));
            $query=DB::table('projects'); $query->get();
            $this->assertFalse($query->orWhere('project_id',$this->otherIds['projects'])->get()->contains('company_id',$this->other->company_id));
        });
    }

    public function test_cross_company_updates_and_deletes_affect_no_rows(): void
    {
        app(CompanyContext::class)->forCompany(1,function () {
            foreach ($this->otherIds as $table=>$id) {
                $query=DB::table($table)->where(CompanyTables::KEYS[$table],$id);
                $this->assertSame(0,(clone $query)->update(['company_id'=>1]),$table);
                $this->assertSame(0,(clone $query)->delete(),$table);
            }
        });
        $this->assertTrue(DB::table('projects')->where('project_id',$this->otherIds['projects'])->exists());
    }

    public function test_forged_company_ownership_and_parent_references_are_rejected(): void
    {
        app(CompanyContext::class)->forCompany(1,function () {
            foreach ([['company_id'=>$this->other->company_id],['project_client'=>$this->otherIds['clients']],['project_engineer'=>$this->other->user_id]] as $data) {
                try { DB::table('projects')->where('project_id',$this->firstIds['projects'])->update($data); $this->fail('Foreign ownership accepted'); }
                catch (ValidationException $e) { $this->assertNotEmpty($e->errors()); }
            }
            foreach (CompanyTables::REFERENCES as $table=>$refs) {
                foreach ($refs as $column=>$parent) {
                    if (!isset($this->otherIds[$parent])) { continue; }
                    try { DB::table($table)->whereRaw('1=0')->update([$column=>$this->otherIds[$parent]]); $this->fail($table.'.'.$column.' accepted a foreign reference'); }
                    catch (ValidationException $e) { $this->assertArrayHasKey($column,$e->errors()); }
                }
            }
        });
    }

    public function test_joins_and_report_queries_cannot_attach_another_company(): void
    {
        app(CompanyContext::class)->forCompany(1,function () {
            $rows=DB::table('projects as p')->leftJoin('clients as c',fn ($j)=>$j->on('c.client_id','=',DB::raw((string)$this->otherIds['clients'])))
                ->select('p.company_id','c.client_name')->get();
            $this->assertTrue($rows->every(fn ($row)=>$row->client_name===null));
            $this->assertSame(0,DB::table('labour_payments')->where('reference','Company B private payment')->count());
        });
    }

    public function test_union_bindings_and_inventory_queries_keep_company_boundaries(): void
    {
        app(CompanyContext::class)->forCompany(1,function () {
            $a=DB::table('projects')->where('company_id',$this->other->company_id)->select('project_id');
            $b=DB::table('projects')->where('company_id',$this->other->company_id)->select('project_id');
            $combined=$a->unionAll($b);
            $this->assertSame(substr_count($combined->toSql(),'?'),count($combined->getBindings()));
            $this->assertSame(substr_count($combined->toSql(),'?'),count($combined->getBindings()));
            $this->assertCount(0,DB::query()->fromSub($combined,'sites')->get());
            $material=DB::table('materials')->first();
            $balance=app(\App\Services\SiteInventory::class)->minimumAvailable($this->firstIds['projects'],$material->material_id,$material->material_unit,'2026-12-04');
            $this->assertIsFloat($balance);
        });
    }

    public function test_missing_company_context_reads_nothing_and_cannot_write(): void
    {
        $context=app(CompanyContext::class);$context->requestActive=true;$context->id=null;
        try {
            foreach (CompanyTables::KEYS as $table=>$key) { $this->assertSame(0,DB::table($table)->count(),$table); }
            try { DB::table('units')->insert(['unit_name'=>'Unowned']); $this->fail('Unowned insert accepted'); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        } finally { $context->requestActive=false; }
    }

    public function test_company_code_disambiguates_duplicate_usernames(): void
    {
        $code=DB::table('companies')->where('id',$this->other->company_id)->value('code');
        $this->post('/', ['company_code'=>$code,'user_lname'=>'admin','user_password'=>$this->password])->assertRedirect(route('user.projects'));
        $this->assertAuthenticatedAs($this->other);
        Auth::logout();$this->flushSession();
        $this->post('/', ['company_code'=>'AASHISH','user_lname'=>'admin','user_password'=>$this->password])->assertSessionHas('error','Unable to sign in with those details.');
        $this->assertGuest();
    }

    public function test_self_signup_creates_an_isolated_admin_and_editable_defaults(): void
    {
        $data=$this->signupData('SELF'.strtoupper(Str::random(7)));
        $this->post('/signup',$data)->assertRedirect(route('user.company'));
        $user=Auth::user();$this->assertNotSame(1,$user->company_id);$this->assertFalse($user->is_platform_admin);
        app(CompanyContext::class)->forCompany($user->company_id,function () use ($user) {
            $this->assertTrue($user->isCompanyAdmin());$this->assertSame(7,DB::table('roles')->count());
            $this->assertSame(1,DB::table('users')->count());$this->assertSame(0,DB::table('projects')->count());
            $this->assertSame(0,DB::table('clients')->count());$this->assertSame(0,DB::table('vendors')->count());
            $this->assertGreaterThan(10,DB::table('units')->count());
            $this->assertSame('Independent Builders',DB::table('settings')->value('settings_company'));
        });
        $this->get('/user/company')->assertOk()->assertSee($data['company_code']);
        $this->get('/platform')->assertForbidden();
    }

    public function test_a_new_company_can_add_its_team_client_and_first_project_with_boq(): void
    {
        $this->post('/signup',$this->signupData('FIRST'.strtoupper(Str::random(7))))->assertSessionHasNoErrors();
        $owner=Auth::user(); $members=[];
        foreach (['engineer','incharge'] as $key) {
            $role=DB::table('roles')->where('company_id',$owner->company_id)->where('role_key',$key)->value('role_id');
            $this->post('/user/add_user',['submit'=>1,'user_role'=>$role,'user_name'=>'Workspace '.$key,'user_lname'=>$key,
                'user_email'=>strtolower(Str::random(12)).'@example.test','user_phone'=>'9900000000','user_password'=>$this->password])
                ->assertSessionHasNoErrors()->assertSessionHas('success','User Added Successfully');
            $members[$key]=DB::table('users')->where('company_id',$owner->company_id)->where('user_lname',$key)->value('user_id');
        }
        $this->get('/user/add_project')->assertOk()->assertSee('Workspace engineer');
        $this->post('/user/add_client',['submit'=>1,'client_name'=>'New workspace client','client_email'=>'client@example.test',
            'client_phone'=>'9900000001','client_address'=>'Hyderabad'])->assertSessionHasNoErrors()->assertSessionHas('success','Client Added Successfully');
        $client=DB::table('clients')->where('company_id',$owner->company_id)->value('client_id');
        $sheet=new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $sheet->getActiveSheet()->fromArray([['No','Item','Unit','Quantity','Rate','Notes'],[1,'First site masonry','Sqm',10,100,'Workspace BOQ']]);
        $path=tempnam(sys_get_temp_dir(),'company-boq-');
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
            $this->post('/user/add_project',['submit'=>1,'project_name'=>'First workspace site','project_location'=>'Hyderabad',
                'project_client'=>$client,'project_engineer'=>$members['engineer'],'project_start'=>'2026-12-04',
                'project_end'=>'2027-12-04','project_budget'=>1000,
                'boq_file'=>new \Illuminate\Http\UploadedFile($path,'boq.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',null,true)])
                ->assertSessionHasNoErrors()->assertSessionHas('success','Project Added Successfully');
        } finally { if (is_file($path)) { unlink($path); } }
        $site=DB::table('projects')->where('company_id',$owner->company_id)->first();
        $this->assertNotNull($site);
        $this->assertDatabaseHas('project_boqs',['company_id'=>$owner->company_id,'pboq_project'=>$site->project_id,'pboq_unit'=>'Sqm']);
        $this->post('/user/workspace/select',['project_id'=>$site->project_id])->assertRedirect();
        $this->get('/user/add_daily_work')->assertOk()->assertSee('Workspace incharge');
        $this->actingAs($this->owner)->postJson('/user/get_projects')->assertOk()->assertDontSee('First workspace site');
    }

    public function test_signup_cannot_choose_privileges_or_reuse_an_existing_identity(): void
    {
        $data=$this->signupData('SAFE'.strtoupper(Str::random(7)));
        $this->post('/signup',$data+['is_platform_admin'=>true])->assertSessionHasErrors('is_platform_admin');
        $this->post('/signup',array_replace($data,['email'=>$this->other->user_email]))->assertSessionHasErrors('email');
        $this->assertFalse(DB::table('companies')->where('code',$data['company_code'])->exists());
        $this->assertArrayNotHasKey('password',session('_old_input',[]));
    }

    public function test_cross_company_routes_exports_and_private_files_deny_access(): void
    {
        $this->actingAs($this->owner);
        $this->get('/user/edit_project/'.$this->otherIds['projects'])->assertRedirect();
        $this->post('/user/workspace/select',['project_id'=>$this->otherIds['projects']])->assertNotFound();
        $ref=app(\App\Services\PublicReference::class)->encode('vendors',$this->otherIds['vendors']);
        $this->get('/user/files/vendor/'.$ref)->assertNotFound();
        $this->get('/user/reports?project='.$this->otherIds['projects'])->assertSessionHasErrors('project');
    }

    public function test_company_administrators_cannot_change_other_companies_or_platform_access(): void
    {
        $this->actingAs($this->other)->get('/platform')->assertForbidden();
        $this->post('/platform',['company'=>1,'name'=>'Hijacked','status'=>'active','plan'=>'growth','site_limit'=>99])->assertForbidden();
        $this->postJson('/user/edit_user/'.$this->owner->user_id,['is_platform_admin'=>true])->assertStatus(422);
    }

    public function test_suspended_company_sessions_stop_working(): void
    {
        DB::table('companies')->where('id',$this->other->company_id)->update(['status'=>'suspended']);
        $this->actingAs($this->other)->get('/user/projects')->assertRedirect(route('user.login'));
        $this->assertGuest();
    }

    public function test_site_limits_and_last_administrator_are_enforced_on_the_server(): void
    {
        DB::table('companies')->where('id',$this->other->company_id)->update(['site_limit'=>1]);
        app(CompanyContext::class)->forCompany($this->other->company_id,function () {
            $copy=(array)DB::table('projects')->first();unset($copy['project_id']);
            try { DB::table('projects')->insert($copy);$this->fail('Site limit bypassed'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('project_name',$e->errors()); }
            try { DB::table('users')->where('user_id',$this->other->user_id)->update(['user_status'=>0]);$this->fail('Last admin disabled'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('user_role',$e->errors()); }
        });
    }

    public function test_upload_and_smtp_paths_belong_to_the_company(): void
    {
        Storage::fake('personal');
        app(CompanyContext::class)->forCompany(1,fn()=>app(\App\Services\ServiceSecrets::class)->storeSmtp('Company-A-test-secret'));
        app(CompanyContext::class)->forCompany($this->other->company_id,function () {
            $path=app(\App\Services\PrivateUploads::class)->path('vendor','same-name.jpg');
            $this->assertStringStartsWith('companies/'.$this->other->company_id.'/',$path);
            app(\App\Services\ServiceSecrets::class)->storeSmtp('Company-B-test-secret');
            Storage::disk('personal')->assertExists('companies/'.$this->other->company_id.'/integration-secrets/smtp.enc');
        });
        Storage::disk('personal')->assertExists('integration-secrets/smtp.enc');
    }
}
