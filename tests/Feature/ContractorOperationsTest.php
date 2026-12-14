<?php
namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectBoq;
use App\Models\User;
use App\Services\AccountantClose;
use App\Services\DayEndReview;
use App\Services\OperationsSchema;
use App\Services\SiteInventory;
use App\Services\SiteReportService;
use App\Services\WageStatement;
use App\Tenancy\CompanyContext;
use App\Tenancy\CompanyOnboarding;
use App\Tenancy\CompanyTables;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ContractorOperationsTest extends TestCase
{
    use DatabaseTransactions;
    private User $owner;
    private User $reviewer;
    private Project $site;
    private Project $destination;
    private ProjectBoq $boq;
    private object $material;
    private int $subcontractor;
    private int $category;

    protected function setUp(): void
    {
        parent::setUp(); Carbon::setTestNow('2026-12-14 12:00:00');
        $this->assertTrue(app(OperationsSchema::class)->ready(),'Run the additive contractor-operations migration on the isolated test database.');
        $this->owner=User::where('company_id',1)->where('user_role',1)->firstOrFail();
        $this->reviewer=$this->owner->replicate(); $this->reviewer->user_lname='ops-reviewer-'.Str::random(8); $this->reviewer->user_email='ops-'.Str::random(8).'@example.test'; $this->reviewer->save();
        $p=Project::withoutGlobalScopes()->firstOrFail();
        $this->site=$p->replicate(); $this->site->project_name='Operations A'; $this->site->save();
        $this->destination=$p->replicate(); $this->destination->project_name='Operations B'; $this->destination->save();
        $this->boq=ProjectBoq::withoutGlobalScopes()->firstOrFail()->replicate();
        $this->boq->fill(['pboq_project'=>$this->site->project_id,'pboq_item'=>'Concrete measurable scope','pboq_unit'=>'Cum','pboq_qty'=>100,'pboq_rate'=>200,'pboq_amount'=>20000])->save();
        $this->material=DB::table('materials')->first();
        $this->subcontractor=(int)DB::table('subcontractors')->value('subcontractor_id');
        $this->category=(int)DB::table('category')->value('category_id');
        Storage::fake('evidence');
    }
    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }
    private function selected(?User $u=null,?Project $p=null): static { return $this->actingAs($u??$this->owner)->withSession(['workspace_project_id'=>($p??$this->site)->project_id]); }
    private function keyed(array $data): array { return array_replace($data,['submission_key'=>(string)Str::uuid()]); }
    private function stock(float $qty=100): void
    {
        DB::table('assign_materials')->insert(['amaterial_project'=>$this->site->project_id,'amaterial_material'=>$this->material->material_id,
            'amaterial_category'=>$this->material->material_category,'amaterial_unit'=>$this->material->material_unit,'amaterial_qty'=>$qty,'amaterial_date'=>'2026-12-10',
            'amaterial_added_on'=>now(),'amaterial_updated_on'=>now(),'amaterial_added_by'=>$this->owner->user_id,'amaterial_updated_by'=>$this->owner->user_id,'amaterial_status'=>1]);
    }
    private function measurement(array $extra=[]): array
    {
        return $this->keyed(array_replace(['boq_id'=>$this->boq->pboq_id,'measured_on'=>'2026-12-14','description'=>'Ground-floor concrete','location'=>'Block A',
            'method'=>'volume','count'=>2,'length'=>2,'width'=>1,'height'=>1,'notes'=>'Measured from shuttering dimensions'],$extra));
    }
    private function approvedMeasurement(float $qty=4): int
    {
        $this->selected()->post('/user/measurements',$this->measurement(['method'=>'direct','quantity'=>$qty]))->assertRedirect();
        $id=(int)DB::table('measurements')->where('project_id',$this->site->project_id)->max('id');
        $this->selected($this->reviewer)->post('/user/measurements/'.$id.'/review',$this->keyed(['decision'=>'approved','revision'=>1,'review_note'=>'Verified on site']))->assertRedirect();
        return $id;
    }

    public function test_new_pages_require_a_project_and_render_in_the_existing_shell(): void
    {
        $this->actingAs($this->owner)->get('/user/transfers')->assertRedirect(route('user.projects'));
        foreach(['transfers','client-changes','measurements','ra-bills','wage-statement','day-close','accountant-close'] as $path) {
            $this->selected()->get('/user/'.$path)->assertOk()->assertSee('Operations A')->assertSee('data-navigation="project"',false);
        }
    }
    public function test_transfer_requires_receipt_and_reconciles_both_sites_without_touching_central_stock(): void
    {
        $this->stock(100); $central=DB::table('stocks')->where('stock_material',$this->material->material_id)->value('stock_qty');
        $payload=$this->keyed(['to_project_id'=>$this->destination->project_id,'material_id'=>$this->material->material_id,'dispatched_on'=>'2026-12-14','quantity'=>40,'reference'=>'MOVE-001']);
        $this->selected()->post('/user/transfers',$payload)->assertRedirect();
        $this->post('/user/transfers',$payload)->assertRedirect();
        $this->post('/user/transfers',array_replace($payload,['quantity'=>30]))->assertStatus(409);
        $id=DB::table('material_transfers')->where('reference','MOVE-001')->value('id');
        $this->assertSame(1,DB::table('material_transfers')->where('reference','MOVE-001')->count());
        $this->assertEquals(60,app(SiteInventory::class)->minimumAvailable($this->site->project_id,$this->material->material_id,$this->material->material_unit,'2026-12-14'));
        $receipt=$this->keyed(['received_on'=>'2026-12-14','quantity'=>25]);
        $this->post('/user/transfers/'.$id.'/receive',$receipt)->assertNotFound();
        $this->selected(null,$this->destination)->post('/user/transfers/'.$id.'/receive',$receipt)->assertRedirect();
        $this->post('/user/transfers/'.$id.'/receive',$receipt)->assertRedirect();
        $this->post('/user/transfers/'.$id.'/receive',$this->keyed(['received_on'=>'2026-12-14','quantity'=>16]))->assertSessionHasErrors('quantity');
        $this->post('/user/transfers/'.$id.'/receive',$this->keyed(['received_on'=>'2026-12-14','quantity'=>15]))->assertRedirect();
        $this->assertDatabaseHas('material_transfers',['id'=>$id,'received_qty'=>40,'status'=>'received']);
        $rows=app(SiteReportService::class)->materials([$this->site->project_id,$this->destination->project_id],'2026-12-14','2026-12-14');
        $this->assertEquals(100,array_sum(array_column($rows,'closing')));
        $this->assertEquals($central,DB::table('stocks')->where('stock_material',$this->material->material_id)->value('stock_qty'));
        $this->get('/user/transfers/'.$id)->assertOk()->assertSee('MOVE-001');
    }
    public function test_transfer_cannot_overdraw_backdated_stock_or_use_a_foreign_company_destination(): void
    {
        $this->stock(10);
        $this->selected()->post('/user/transfers',$this->keyed(['to_project_id'=>$this->destination->project_id,'material_id'=>$this->material->material_id,'dispatched_on'=>'2026-12-09','quantity'=>1,'reference'=>'EARLY']))->assertSessionHasErrors('quantity');
        $other=app(CompanyOnboarding::class)->create(['company_name'=>'Foreign firm','company_code'=>'FOREIGN'.Str::upper(Str::random(5)),'name'=>'Owner','username'=>'admin','email'=>Str::random(10).'@example.test','password'=>'Test-Password-888888']);
        app(CompanyContext::class)->system(function() use($other) {
            $p=(array)DB::table('projects')->where('project_id',$this->destination->project_id)->first(); unset($p['project_id']);$p['company_id']=$other->company_id;
            DB::table('projects')->insert($p);
        });
        $foreignId=app(CompanyContext::class)->system(fn()=>DB::table('projects')->where('company_id',$other->company_id)->value('project_id'));
        $this->selected()->post('/user/transfers',$this->keyed(['to_project_id'=>$foreignId,'material_id'=>$this->material->material_id,'dispatched_on'=>'2026-12-14','quantity'=>1,'reference'=>'FORGED']))->assertSessionHasErrors('to_project_id');
    }
    public function test_delivery_damage_only_adds_accepted_stock_and_replacements_close_the_order_once(): void
    {
        $order=\App\Models\Order::firstOrFail()->replicate();
        $order->fill(['order_po_no'=>'OPS-PO','order_qty'=>50,'order_material'=>$this->material->material_id,'order_unit'=>$this->material->material_unit]);$order->save();
        $before=(float)DB::table('stocks')->where('stock_material',$this->material->material_id)->value('stock_qty');
        $payload=$this->keyed(['odelivery_date'=>'2026-12-14','arrived_qty'=>50,'rejected_qty'=>3,'odelivery_dc'=>'DC-1','notes'=>'Three bags torn','attachment'=>UploadedFile::fake()->image('damage.jpg')]);
        $this->selected()->post('/user/add_order_delivery/'.$order->order_id,$payload)->assertRedirect();
        $this->post('/user/add_order_delivery/'.$order->order_id,$payload)->assertRedirect();
        $case=DB::table('delivery_cases')->where('order_id',$order->order_id)->first();
        $this->assertEquals(47,\App\Helpers\Helper::orderStatus($order->order_id));
        $this->assertEquals($before+47,DB::table('stocks')->where('stock_material',$this->material->material_id)->value('stock_qty'));
        $this->post('/user/delivery-cases/'.$case->id.'/supplier',$this->keyed(['revision'=>1,'supplier_status'=>'acknowledged','supplier_contact'=>'Supplier dispatch desk','supplier_note'=>'Replacement confirmed']))->assertRedirect();
        $this->post('/user/add_order_delivery/'.$order->order_id,$this->keyed(['odelivery_date'=>'2026-12-14','arrived_qty'=>3,'rejected_qty'=>0,'odelivery_dc'=>'DC-2','replacement_case_id'=>$case->id]))->assertRedirect();
        $this->assertDatabaseHas('delivery_cases',['id'=>$case->id,'replaced_qty'=>3,'supplier_status'=>'acknowledged']);
        $this->assertEquals(50,\App\Helpers\Helper::orderStatus($order->order_id));
        $this->post('/user/add_order_delivery/'.$order->order_id,$this->keyed(['odelivery_date'=>'2026-12-14','arrived_qty'=>1,'rejected_qty'=>0,'odelivery_dc'=>'DC-3']))->assertSessionHasErrors('arrived_qty');
        $this->get('/user/order_delivery/'.$order->order_id)->assertOk()->assertSee('Order fully delivered');
        $this->get('/user/delivery-cases/'.$case->id)->assertOk()->assertSee('Replacement confirmed');
        $file=DB::table('ops_files')->where('resource','delivery_case')->where('resource_id',$case->id)->first();
        $this->get('/user/operations/files/'.$file->id)->assertOk();
    }
    public function test_client_approval_creates_one_extra_boq_and_preserves_request_and_decision_history(): void
    {
        $payload=$this->keyed(['title'=>'Client adds balcony tiles','description'=>'Additional finish outside original scope','requested_by'=>'Client representative','requested_on'=>'2026-12-14','quantity'=>20,'unit'=>'Sqm','rate'=>500]);
        $this->selected()->post('/user/client-changes',$payload)->assertRedirect();
        $id=DB::table('client_changes')->where('project_id',$this->site->project_id)->value('id');
        $decision=$this->keyed(['decision'=>'approved','revision'=>1,'rate'=>600,'client_confirmation'=>'Signed variation VC-01','decision_note'=>'Price agreed before execution']);
        $this->post('/user/client-changes/'.$id.'/decision',$decision)->assertRedirect();
        $this->post('/user/client-changes/'.$id.'/decision',$decision)->assertRedirect();
        $this->assertDatabaseCount('ops_events',2);
        $boq=DB::table('project_boqs')->where('pboq_project',$this->site->project_id)->where('pboq_extra',1)->first();
        $this->assertEquals(12000,$boq->pboq_amount);
        $this->get('/user/client-changes/'.$id)->assertOk()->assertSee('Signed variation VC-01');
        $this->post('/user/client-changes/'.$id,$this->keyed(array_replace($payload,['revision'=>2,'reason'=>'Late edit'])))->assertStatus(409);
    }
    public function test_measurement_calculation_independent_review_and_correction_clear_the_decision(): void
    {
        $this->selected()->post('/user/measurements',$this->measurement(['quantity'=>999]))->assertRedirect();
        $id=DB::table('measurements')->where('project_id',$this->site->project_id)->value('id');
        $this->assertDatabaseHas('measurements',['id'=>$id,'quantity'=>4,'state'=>'pending']);
        $review=$this->keyed(['decision'=>'approved','revision'=>1,'review_note'=>'Measured']);
        $this->post('/user/measurements/'.$id.'/review',$review)->assertForbidden();
        $this->selected($this->reviewer)->post('/user/measurements/'.$id.'/review',$review)->assertRedirect();
        $this->selected()->post('/user/measurements/'.$id,$this->measurement(['length'=>3,'revision'=>1,'reason'=>'Corrected shutter length']))->assertRedirect();
        $this->assertDatabaseHas('measurements',['id'=>$id,'quantity'=>6,'state'=>'pending','revision'=>2,'reviewed_by'=>null]);
        $this->selected($this->reviewer)->post('/user/measurements/'.$id.'/review',$this->keyed(['decision'=>'approved','revision'=>1,'review_note'=>'Stale decision']))->assertStatus(409);
        $this->get('/user/measurements/'.$id)->assertOk()->assertSee('Corrected shutter length');
    }
    public function test_billing_prevents_double_billing_uses_snapshots_and_exports_real_files(): void
    {
        $measurement=$this->approvedMeasurement(4);
        $draft=$this->keyed(['number'=>'RA-001','bill_date'=>'2026-12-14','retention'=>50,'deduction'=>25,'tax'=>100,'adjustment_note'=>'Agreed amounts reviewed by accounts']);
        $this->selected()->post('/user/ra-bills',$draft)->assertRedirect();
        $this->post('/user/ra-bills',$draft)->assertRedirect();
        $id=DB::table('ra_bills')->where('project_id',$this->site->project_id)->value('id');
        $this->assertDatabaseHas('ra_bills',['id'=>$id,'gross'=>800,'net'=>825]);
        $this->post('/user/measurements/'.$measurement,$this->measurement(['revision'=>1,'reason'=>'Cannot edit reserved quantity']))->assertStatus(409);
        $this->post('/user/ra-bills/'.$id.'/decision',$this->keyed(['decision'=>'issued','note'=>'Self approval attempt']))->assertForbidden();
        $this->selected($this->reviewer)->post('/user/ra-bills/'.$id.'/decision',$this->keyed(['decision'=>'issued','note'=>'Verified amounts and source measurements']))->assertRedirect();
        $this->get('/user/ra-bills/'.$id)->assertOk()->assertSee('RA-001');
        $pdf=$this->get('/user/ra-bills/'.$id.'?format=pdf')->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertStringStartsWith('%PDF-',$pdf->getContent());
        $xlsx=$this->get('/user/ra-bills/'.$id.'?format=xlsx')->assertOk();
        $book=IOFactory::load($xlsx->baseResponse->getFile()->getPathname());$this->assertEquals(4,$book->getSheet(0)->getCell('D2')->getValue());$book->disconnectWorksheets();
        $this->selected()->post('/user/ra-bills',$this->keyed(array_replace($draft,['number'=>'RA-002'])))->assertSessionHasErrors('number');
        $this->approvedMeasurement(3);
        $this->selected()->post('/user/ra-bills',$this->keyed(array_replace($draft,['number'=>'RA-002'])))->assertRedirect();
        $bill2=DB::table('ra_bills')->where('number','RA-002')->first();
        $this->assertDatabaseHas('ra_bill_lines',['bill_id'=>$bill2->id,'previous_qty'=>4,'current_qty'=>3]);
    }
    public function test_voiding_a_draft_releases_measurements_and_keeps_bill_history(): void
    {
        $m=$this->approvedMeasurement();
        $this->selected()->post('/user/ra-bills',$this->keyed(['number'=>'VOID-001','bill_date'=>'2026-12-14','retention'=>0,'deduction'=>0,'tax'=>0,'adjustment_note'=>'No adjustments']))->assertRedirect();
        $b=DB::table('ra_bills')->where('number','VOID-001')->first();
        $this->post('/user/ra-bills/'.$b->id.'/decision',$this->keyed(['decision'=>'void','note'=>'Revise before issue']))->assertRedirect();
        $this->assertDatabaseHas('ra_bill_measurements',['bill_id'=>$b->id,'measurement_id'=>$m,'reserved_measurement_id'=>null]);
        $this->assertDatabaseHas('ra_bills',['id'=>$b->id,'state'=>'void']);
        $this->post('/user/measurements/'.$m,$this->measurement(['revision'=>1,'reason'=>'Released draft corrected']))->assertRedirect();
    }
    public function test_accountant_pack_includes_evidence_flags_missing_receipts_and_rejects_stale_review(): void
    {
        $payload=$this->keyed(['spent_on'=>'2026-12-14','payee'=>'=HYPERLINK("bad")','category'=>'Transport','reference'=>'EXP-01','amount'=>350]);
        $this->selected()->post('/user/accountant-close/expense',$payload)->assertRedirect();
        $this->post('/user/accountant-close/expense',$payload)->assertRedirect();
        $pack=app(AccountantClose::class)->build($this->site->project_id,'2026-12-14','2026-12-20');
        $this->assertCount(1,$pack['exceptions']);
        $review=$this->keyed(['week_start'=>'2026-12-14','fingerprint'=>$pack['fingerprint'],'note'=>'Receipt pending']);
        $id=DB::table('site_expenses')->where('reference','EXP-01')->value('id');
        $this->post('/user/accountant-close/attachment',$this->keyed(['resource'=>'expense','record_id'=>$id,'attachment'=>UploadedFile::fake()->image('receipt.jpg')]))->assertRedirect();
        $this->post('/user/accountant-close/review',$review)->assertStatus(409);
        $this->get('/user/accountant-close')->assertOk()->assertSee('Supporting file');
        $xlsx=$this->get('/user/accountant-close?format=xlsx')->assertOk();
        $book=IOFactory::load($xlsx->baseResponse->getFile()->getPathname());$cell=$book->getSheetByName('Transactions')->getCell('D2');$this->assertEquals('s',$cell->getDataType());$book->disconnectWorksheets();
        $zip=$this->get('/user/accountant-close?format=zip')->assertOk();
        $archive=new \ZipArchive;$archive->open($zip->baseResponse->getFile()->getPathname());$this->assertEquals(3,$archive->numFiles);$archive->close();
    }
    public function test_day_end_review_preserves_exceptions_and_detects_a_changed_list(): void
    {
        $this->selected()->get('/user/day-close')->assertOk()->assertSee('No attendance recorded');
        $items=app(DayEndReview::class)->exceptions($this->site->project_id,'2026-12-14');
        $payload=$this->keyed(['review_date'=>'2026-12-14','fingerprint'=>DayEndReview::fingerprint($items),'note'=>'No crew on site; owner informed']);
        $this->post('/user/day-close',$payload)->assertRedirect();
        $this->assertDatabaseHas('day_close_reviews',['project_id'=>$this->site->project_id]);
        $this->post('/user/accountant-close/expense',$this->keyed(['spent_on'=>'2026-12-14','payee'=>'Site cab','category'=>'Transport','reference'=>'CAB','amount'=>100]))->assertRedirect();
        $this->post('/user/day-close',$this->keyed(array_diff_key($payload,['submission_key'=>true])))->assertStatus(409);
    }
    public function test_non_finance_roles_cannot_read_money_or_approve_bills_even_if_permissions_are_granted(): void
    {
        $role=DB::table('roles')->where('role_key','engineer')->where('company_id',1)->value('role_id');
        $engineer=$this->reviewer; $engineer->user_role=$role; $engineer->save();
        foreach(DB::table('module_permissions')->whereIn('mpermission_slug',['user.wage_statement','user.accountant_close','user.ra_bills'])->get() as $p) {
            DB::table('role_permissions')->insert(['rpermission_role'=>$role,'rpermission_permission'=>$p->mpermission_id,'rpermission_added_on'=>now(),'rpermission_updated_on'=>now(),'rpermission_added_by'=>1,'rpermission_updated_by'=>1,'rpermission_status'=>1]);
        }
        foreach(['wage-statement','accountant-close','ra-bills'] as $path) { $this->selected($engineer)->get('/user/'.$path)->assertForbidden(); }
        $this->post('/user/client-changes',$this->keyed(['title'=>'Hidden price','description'=>'Test','requested_by'=>'Client','requested_on'=>'2026-12-14','quantity'=>1,'unit'=>'Nos','rate'=>1234]))->assertSessionHasErrors('rate');
    }
    public function test_wage_statement_reconciles_advances_and_preserves_correction_snapshots(): void
    {
        $payload=$this->keyed(['ltracker_project'=>$this->site->project_id,'ltracker_date'=>'2026-12-14','ltracker_subcontractor'=>$this->subcontractor,
            'ltracker_incharge'=>$this->owner->user_id,'ltracker_shift'=>1,'ltracker_in'=>'08:00','ltracker_out'=>'18:00',
            'workers'=>['CATEGORY'=>[0=>$this->category],'SKILL'=>[0=>1],'MALE'=>[0=>2],'FEMALE'=>[0=>1],'WAGE'=>[0=>500],
                'OVERTIME_HOURS'=>[0=>2],'OVERTIME_RATE'=>[0=>100]]]);
        $this->selected()->post('/user/add_labour_tracker',$payload)->assertRedirect();
        $this->post('/user/add_labour_tracker',$payload)->assertRedirect();
        $id=DB::table('labour_trackers')->where('ltracker_project',$this->site->project_id)->value('ltracker_id');
        $this->assertEquals(1,DB::table('labour_trackers')->where('ltracker_project',$this->site->project_id)->count());
        foreach([['advance',500],['payment',1000]] as [$type,$amount]) {
            $this->post('/user/labour-payments',$this->keyed(['subcontractor_id'=>$this->subcontractor,'category_id'=>$this->category,'paid_on'=>'2026-12-14','type'=>$type,'amount'=>$amount,'reference'=>$type.'-OPS']))->assertRedirect();
        }
        $before=app(WageStatement::class)->build($this->site->project_id,$this->subcontractor,$this->category,'2026-12-14','2026-12-20');
        $this->assertEquals(600,$before['summary']['balance']);
        $edit=$payload; $edit['submission_key']=(string)Str::uuid(); $edit['workers']['WAGE'][0]=550; $edit['ltracker_revision']=1; $edit['correction_note']='Agreed daily rate corrected';
        $this->post('/user/edit_labour_tracker/'.$id,$edit)->assertRedirect();
        $after=app(WageStatement::class)->build($this->site->project_id,$this->subcontractor,$this->category,'2026-12-14','2026-12-20');
        $this->assertEquals(750,$after['summary']['balance']); $this->assertCount(2,$after['events']);
        $event=DB::table('attendance_events')->where('tracker_id',$id)->where('revision',2)->first();
        $this->assertEquals(2100,json_decode($event->before_data,true)['entry']['ltracker_total']);
        $this->assertEquals(2250,json_decode($event->after_data,true)['entry']['ltracker_total']);
        $url='/user/wage-statement?start=2026-12-14&end=2026-12-20&subcontractor_id='.$this->subcontractor.'&category_id='.$this->category;
        $this->get($url)->assertOk()->assertSee('Agreed daily rate corrected');
        $this->get($url.'&format=xlsx')->assertOk();
    }
    public function test_new_records_and_private_files_are_hidden_from_another_company_and_wrong_project(): void
    {
        $this->selected()->post('/user/client-changes',$this->keyed(['title'=>'Private variation','description'=>'Private scope','requested_by'=>'Client','requested_on'=>'2026-12-14','quantity'=>1,'unit'=>'Nos','attachment'=>UploadedFile::fake()->image('private.jpg')]))->assertRedirect();
        $id=DB::table('client_changes')->where('project_id',$this->site->project_id)->value('id');$file=DB::table('ops_files')->where('resource','change')->where('resource_id',$id)->first();
        $this->selected(null,$this->destination)->get('/user/client-changes/'.$id)->assertNotFound();
        $this->get('/user/operations/files/'.$file->id)->assertNotFound();
        $other=app(CompanyOnboarding::class)->create(['company_name'=>'Other company','company_code'=>'OPS'.Str::upper(Str::random(7)),'name'=>'Owner','username'=>'admin','email'=>Str::random(12).'@example.test','password'=>'Test-Password-888888']);
        app(CompanyContext::class)->forCompany($other->company_id,function() {
            foreach(['client_changes','ops_files','ops_events','material_transfers','measurements','ra_bills'] as $table) { $this->assertSame(0,DB::table($table)->where('company_id',1)->orWhere('company_id',1)->count(),$table); }
        });
        $this->actingAs($other)->withSession(['workspace_project_id'=>$this->site->project_id])->get('/user/client-changes/'.$id)->assertRedirect(route('user.projects'));
    }
}
