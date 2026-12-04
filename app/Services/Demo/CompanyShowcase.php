<?php

namespace App\Services\Demo;

use App\Services\WageCalculator;
use App\Services\WorkflowSchema;
use App\Tenancy\CompanyContext;
use App\Tenancy\CompanyOnboarding;
use App\Tenancy\CompanyTables;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Isolated sample dataset builder used only by the console command and temporary owner-requested bootstrap. */
class CompanyShowcase
{
    private int $actor;
    private CarbonImmutable $asOf;
    private array $users = [];
    private array $categories = [];
    private array $units = [];
    private array $materialCategories = [];
    private array $subcontractors = [];
    private array $vendors = [];
    private array $materials = [];
    private array $received = [];
    private array $allocated = [];
    private array $returned = [];
    private array $credentials = [];
    private const NOTE = 'Fictional demonstration record. Not for live operations.';

    public function create(string $code, CarbonImmutable $asOf): array
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/\A[A-Z][A-Z0-9]{2,23}\z/', $code)) {
            throw ValidationException::withMessages(['company_code' => 'Use 3–24 letters/numbers, starting with a letter.']);
        }
        $context = app(CompanyContext::class);
        if (!$context->ready() || !app(WorkflowSchema::class)->ready()) {
            throw new \RuntimeException('Install the existing company and workflow migrations before creating the demo.');
        }
        $this->asOf = $asOf->startOfDay();
        $this->users = $this->subcontractors = $this->vendors = $this->materials = [];
        $this->received = $this->allocated = $this->returned = $this->credentials = [];
        return DB::transaction(function () use ($code, $context) {
            // Refuse reruns rather than overwriting a workspace that somebody has started using.
            if (DB::table('companies')->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['company_code' => 'That company code already exists. No records were changed.']);
            }
            $adminPassword = $this->password();
            $admin = app(CompanyOnboarding::class)->create([
                'company_name' => 'Meridian Buildworks — DEMO', 'company_code' => $code,
                'name' => 'Demo Administrator', 'username' => 'admin',
                'email' => strtolower($code).'-admin@example.invalid', 'phone' => '', 'password' => $adminPassword,
            ]);
            $this->actor = $admin->user_id;
            $this->users['admin'] = $admin->user_id;
            $this->credentials[] = ['role' => 'Administrator', 'username' => 'admin', 'password' => $adminPassword];
            return $context->forCompany($admin->company_id, function () use ($admin, $code) {
                $this->categories = DB::table('category')->pluck('category_id', 'category_name')->all();
                $this->units = DB::table('units')->pluck('unit_id', 'unit_name')->all();
                $this->materialCategories = DB::table('material_category')->pluck('mcategory_id', 'mcategory_name')->all();
                $this->team($code);
                $this->directory();
                $this->catalogueAndOrders();
                $sites = [
                    ['Skyline Residences [DEMO]', 'Gachibowli, Hyderabad', 'Skyline Living [DEMO]', 185000000, 68, 1.2],
                    ['Orion Business Park [DEMO]', 'Kokapet, Hyderabad', 'Orion Commercial [DEMO]', 265000000, 42, 1.5],
                    ['Lakeview Villas [DEMO]', 'Tellapur, Hyderabad', 'Lakeview Communities [DEMO]', 92000000, 81, 0.8],
                ];
                foreach ($sites as $i => $site) { $this->site($i, $site); }
                foreach ($this->materials as $id => $material) {
                    $this->row('stocks', 'stock', ['stock_material' => $id,
                        'stock_qty' => round(($this->received[$id] ?? 0) - ($this->allocated[$id] ?? 0) + ($this->returned[$id] ?? 0), 4)]);
                }
                DB::table('company_events')->insert(['actor_id' => $this->actor, 'action' => 'DEMO_DATA_CREATED',
                    'details' => json_encode(['version' => 1, 'as_of' => $this->date(), 'fictional' => true])]);
                $counts = [];
                foreach (CompanyTables::KEYS as $table => $key) { $counts[$table] = DB::table($table)->count(); }
                return ['company_id' => $admin->company_id, 'company_code' => $code, 'company_name' => 'Meridian Buildworks — DEMO',
                    'as_of' => $this->date(), 'counts' => $counts, 'accounts' => $this->credentials];
            });
        });
    }

    private function password(): string { return Str::random(22).'9a!'; }
    private function date(int $daysAgo = 0): string { return $this->asOf->subDays($daysAgo)->toDateString(); }
    private function row(string $table, string $prefix, array $data, int $daysAgo = 0): int
    {
        $stamp = $this->date($daysAgo).' 10:00:00';
        return DB::table($table)->insertGetId($data + [
            $prefix.'_added_on' => $stamp, $prefix.'_updated_on' => $stamp,
            $prefix.'_added_by' => $this->actor, $prefix.'_updated_by' => $this->actor, $prefix.'_status' => 1,
        ], CompanyTables::KEYS[$table]);
    }

    private function team(string $code): void
    {
        $roles = DB::table('roles')->pluck('role_id', 'role_key');
        foreach ([
            ['md', 'md', 'Arjun Mehta · Demo MD'], ['sales', 'sales', 'Neha Shah · Demo Procurement'],
            ['qms', 'qms', 'Priya Reddy · Demo Quality'], ['accounts', 'accounts', 'Kiran Rao · Demo Accounts'],
            ['engineer1', 'engineer', 'Ravi Kumar · Demo Engineer'], ['engineer2', 'engineer', 'Ananya Iyer · Demo Engineer'],
            ['engineer3', 'engineer', 'Farhan Ali · Demo Engineer'], ['incharge1', 'incharge', 'Suresh Rao · Demo Incharge'],
            ['incharge2', 'incharge', 'Manoj Das · Demo Incharge'], ['incharge3', 'incharge', 'Kavya Nair · Demo Incharge'],
        ] as [$username, $role, $name]) {
            $password = $this->password();
            $this->users[$username] = $this->row('users', 'user', [
                'user_role' => $roles[$role], 'user_name' => $name, 'user_lname' => $username,
                'user_email' => strtolower($code).'-'.$username.'@example.invalid', 'user_phone' => '',
                'user_password' => Hash::make($password), 'user_vpassword' => '',
            ]);
            $this->credentials[] = ['role' => $role, 'username' => $username, 'password' => $password];
        }
    }

    private function directory(): void
    {
        foreach (['RCC & Formwork', 'Masonry', 'Plumbing', 'Electrical', 'Painting', 'Flooring', 'Waterproofing', 'Steel Fixing', 'Landscape', 'Carpentry', 'Facade', 'Earthworks'] as $i => $trade) {
            $this->subcontractors[] = $this->row('subcontractors', 'subcontractor', [
                'subcontractor_name' => $trade.' Partners [DEMO]', 'subcontractor_email' => 'trade'.($i + 1).'@example.invalid',
                'subcontractor_phone' => '', 'subcontractor_address' => 'Hyderabad · fictional demo contact',
            ]);
        }
        foreach (array_keys($this->materialCategories) as $i => $category) {
            foreach (['Meridian', 'Deccan'] as $j => $prefix) {
                $this->vendors[] = $this->row('vendors', 'vendor', [
                    'vendor_category' => $this->materialCategories[$category], 'vendor_name' => 'Demo supplier '.($i * 2 + $j + 1),
                    'vendor_company' => "$prefix $category Supply [DEMO]", 'vendor_mobile' => '', 'vendor_altno' => '',
                    'vendor_location' => ['Balanagar', 'Kukatpally', 'Uppal', 'Kompally'][$i % 4].', Hyderabad',
                    'vendor_type' => $category.' materials', 'vendor_remarks' => self::NOTE.' No real contact details.', 'vendor_trash' => 1,
                ]);
            }
        }
    }

    private function catalogueAndOrders(): void
    {
        $catalogue = [
            ['OPC 53 cement','Cement','Bag',800,385], ['PPC cement','Cement','Bag',600,345],
            ['TMT Fe500D 8mm','Steel/TMT','MT',8,61500], ['TMT Fe500D 12mm','Steel/TMT','MT',12,60500],
            ['TMT Fe500D 16mm','Steel/TMT','MT',10,59800], ['Binding wire','Steel/TMT','Kg',300,72],
            ['M-sand','Sand/Aggregate','Cum',150,1950], ['20mm aggregate','Sand/Aggregate','Cum',120,1650],
            ['River sand','Sand/Aggregate','Cum',80,2450], ['AAC blocks 150mm','Bricks/Blocks','Nos',5000,49],
            ['Red clay bricks','Bricks/Blocks','Nos',12000,8], ['Concrete blocks 200mm','Bricks/Blocks','Nos',2500,62],
            ['PVC conduit 25mm','Electrical','Rmt',1200,28], ['Copper wire 2.5 sqmm','Electrical','Rmt',2000,36],
            ['Distribution board 12-way','Electrical','Nos',12,4200], ['LED downlight 12W','Electrical','Nos',160,260],
            ['CPVC pipe 25mm','Plumbing','Rmt',800,95], ['uPVC waste pipe 110mm','Plumbing','Rmt',500,240],
            ['CPVC elbow 25mm','Plumbing','Nos',300,24], ['Ball valve 25mm','Plumbing','Nos',80,210],
            ['Interior emulsion','Paint','Litre',450,240], ['Exterior weatherproof paint','Paint','Litre',350,310],
            ['Wall primer','Paint','Litre',450,115], ['Wall putty','Paint','Bag',300,680],
            ['Shuttering plywood 12mm','Wood/Ply','Nos',180,1450], ['Door frame hardwood','Wood/Ply','Set',35,3800],
            ['Vitrified floor tile 600x600','Tiles/Marble','Sqm',850,690], ['Granite stair tread','Tiles/Marble','Sqm',180,1950],
            ['Tile adhesive','Tiles/Marble','Bag',160,540], ['Ceramic wall tile','Tiles/Marble','Sqm',450,540],
            ['Waterproofing compound','Hardware','Litre',300,180], ['Anchor fastener M12','Hardware','Nos',400,65],
            ['Safety helmet','Tools','Nos',70,230], ['Reflective safety vest','Tools','Nos',100,140],
            ['Wash basin','Sanitary','Nos',25,1850], ['Wall hung WC','Sanitary','Nos',25,8400],
            ['Toughened glass 10mm','Glass','Sqm',150,2100], ['Aluminium window section','Hardware','Kg',500,320],
            ['Power drill kit','Tools','Set',10,5600], ['GI handrail pipe','Steel/TMT','Rmt',220,370],
        ];
        foreach ($catalogue as $i => [$name,$category,$unit,$base,$rate]) {
            $id = $this->row('materials', 'material', ['material_name' => $name.' [DEMO]',
                'material_category' => $this->materialCategories[$category], 'material_unit' => $this->units[$unit], 'material_hsn' => '']);
            $this->materials[$id] = compact('id','name','category','unit','base','rate');
            $this->received[$id] = $this->allocated[$id] = $this->returned[$id] = 0;
            for ($batch = 0; $batch < 3; $batch++) {
                $categoryIndex=array_search($category,array_keys($this->materialCategories),true);
                $vendor = $this->vendors[$categoryIndex*2+($batch%2)];
                $qty = round($base * 4, 4); $age = [50,16,0][$batch];
                $order = $this->row('orders', 'order', ['order_date' => $this->date($age), 'order_po_no' => sprintf('DEMO-PO-%03d-%d', $i+1, $batch+1),
                    'order_vendor' => $vendor, 'order_material' => $id, 'order_unit' => $this->units[$unit], 'order_qty' => $qty,
                    'order_rate' => $rate, 'order_pay_status' => [3,2,1][$batch]], $age);
                $parts = $batch === 0 ? [[49,.6],[48,.4]] : ($batch === 1 ? [[15,.35],[14,.25]] : []);
                $delivered = 0;
                foreach ($parts as $j => [$days,$fraction]) {
                    $part = round($qty * $fraction, 4); $delivered += $part;
                    $this->row('order_delivery', 'odelivery', ['odelivery_order' => $order, 'odelivery_date' => $this->date($days),
                        'odelivery_qty' => $part, 'odelivery_dc' => sprintf('DEMO-DC-%03d-%d-%d', $i+1, $batch+1, $j+1)], $days);
                }
                $this->received[$id] += $delivered;
                $invoice = round($delivered * $rate, 2);
                $this->row('vendor_ledger', 'vledger', ['vledger_vendor' => $vendor, 'vledger_project' => 0,
                    'vledger_date' => $this->date(max(0,$age-2)), 'vledger_type' => 1, 'vledger_pono' => sprintf('DEMO-PO-%03d-%d',$i+1,$batch+1),
                    'vledger_description' => $name.' · '.['Fully received purchase','Part received purchase','New purchase order'][$batch],
                    'vledger_po_total' => round($qty*$rate,2), 'vledger_invoice' => $invoice,
                    'vledger_paid' => round($invoice * [1,.6,0][$batch],2), 'vledger_remarks' => self::NOTE], max(0,$age-2));
            }
        }
    }

    private function site(int $index, array $site): void
    {
        [$name,$location,$clientName,$budget,$stage,$scale] = $site;
        $client = $this->row('clients', 'client', ['client_name'=>$clientName, 'client_email'=>'client'.($index+1).'@example.invalid',
            'client_phone'=>'', 'client_address'=>$location.' · fictional demo client']);
        $engineer = $this->users['engineer'.($index+1)]; $incharge = $this->users['incharge'.($index+1)];
        $project = $this->row('projects', 'project', ['project_name'=>$name,'project_location'=>$location,'project_client'=>$client,
            'project_engineer'=>$engineer,'project_budget'=>$budget,'project_start'=>$this->date(180-$index*30),
            'project_end'=>$this->asOf->addDays(130+$index*30)->toDateString(),'project_trash'=>1], 180-$index*30);
        $this->boqAndProgress($project,$index,$stage,$scale,$engineer,$incharge);
        $this->dailyWorkAndLabour($project,$index,$engineer,$incharge);
        $this->siteMaterials($project,$scale,$engineer);
        $this->indents($project,$index,$engineer);
        $this->issues($project,$index,$engineer,$incharge);
        $this->subcontractorLedger($project,$index);
        // Give each global purchase ledger a real company-owned site reference.
        $ledgerIds=DB::table('vendor_ledger')->where('vledger_project',0)->orderBy('vledger_id')->limit(40)->pluck('vledger_id');
        DB::table('vendor_ledger')->whereIn('vledger_id',$ledgerIds)->update(['vledger_project'=>$project]);
    }

    private function boqAndProgress(int $project,int $site,int $stage,float $scale,int $engineer,int $incharge): void
    {
        $items = [
            ['Site clearance','Sqm',1500,45,'Earthwork'], ['Foundation excavation','Cum',900,280,'Earthwork'],
            ['PCC below footings','Cum',110,5200,'RCC/Concrete'], ['RCC footings M25','Cum',230,6900,'RCC/Concrete'],
            ['Foundation reinforcement','MT',28,72000,'Steel/Reinforcement'], ['Plinth beam concrete','Cum',95,7100,'RCC/Concrete'],
            ['RCC columns M30','Cum',180,7800,'RCC/Concrete'], ['RCC beams M30','Cum',210,7800,'RCC/Concrete'],
            ['RCC slab M30','Cum',540,7600,'RCC/Concrete'], ['Slab reinforcement','MT',65,73500,'Steel/Reinforcement'],
            ['Formwork to slabs','Sqm',3800,720,'Centering/Shuttering'], ['AAC block masonry','Sqm',2600,1150,'Masonry'],
            ['Internal plaster','Sqm',5200,260,'Plastering'], ['External plaster','Sqm',2800,330,'Plastering'],
            ['Wet area waterproofing','Sqm',650,520,'Waterproofing'], ['Vitrified tile flooring','Sqm',2100,1150,'Flooring/Tiling'],
            ['Bathroom wall tiling','Sqm',850,1050,'Flooring/Tiling'], ['Granite stair treads','Sqm',220,2600,'Flooring/Tiling'],
            ['Water supply piping','Rmt',1800,240,'Plumbing'], ['Wastewater piping','Rmt',1200,340,'Plumbing'],
            ['Electrical conduit','Rmt',3600,95,'Electrical'], ['Copper cable installation','Rmt',5200,82,'Electrical'],
            ['Distribution panels','Nos',18,7900,'Electrical'], ['Hardwood doors','Nos',90,12500,'Carpentry'],
            ['Aluminium windows','Sqm',420,5600,'Finishing'], ['Interior wall painting','Sqm',5600,180,'Painting'],
            ['External texture finish','Sqm',2400,290,'Painting'], ['Landscape and paving','Sqm',950,870,'Finishing'],
            ['Extra: pergola structure','LS',1,145000,'Other'], ['Extra: rainwater recharge pit','Nos',3,32000,'Other'],
        ];
        foreach ($items as $i => [$item,$unit,$qty,$rate,$category]) {
            $qty = $unit==='LS' ? $qty : round($qty*$scale,2);
            $boq = $this->row('project_boqs','pboq',['pboq_project'=>$project,'pboq_item'=>$item.' [DEMO]',
                'pboq_unit'=>$unit,'pboq_qty'=>$qty,'pboq_rate'=>$rate,'pboq_amount'=>round($qty*$rate,2),
                'pboq_remarks'=>self::NOTE,'pboq_extra'=>$i>=28?1:0],40);
            $pct = max(8,min(100,$stage + 32 - $i*2.1));
            $done = round($qty*$pct/100,4); $remaining=$done;
            foreach ([.3,.35,.35] as $j=>$part) {
                $quantity = $j===2 ? round($remaining,4) : round($done*$part,4); $remaining-=$quantity;
                $age = 29-(($i*3+$j*9)%30);
                $state = ($i+$j)%11===0 ? 'rejected' : (($i+$j)%5===0 ? 'pending' : 'approved');
                $entry = $this->row('daily_progress','dprogress',['dprogress_project'=>$project,'dprogress_date'=>$this->date($age),
                    'dprogress_category'=>$this->categories[$category],'dprogress_description'=>$item.' · '.['Zone A','Zone B','Zone C'][$j],
                    'dprogress_boq'=>$boq,'dprogress_qty'=>$quantity,'dprogress_pdone'=>round($quantity/$qty*100,2),
                    'dprogress_location'=>['Block A','Block B','Services zone'][$j].' / Level '.(1+($i%8)),
                    'dprogress_subcontractor'=>$this->subcontractors[$i%12],'dprogress_incharge'=>$incharge,
                    'dprogress_remarks'=>self::NOTE.($state==='rejected'?' Re-measure and resubmit sample.':''),
                    'dprogress_cforward'=>($i+$j)%7===0?1:0,'dprogress_trash'=>1,'dprogress_added_by'=>$engineer],$age);
                DB::table('progress_reviews')->insert(['progress_id'=>$entry,'state'=>$state,'approved_qty'=>$state==='approved'?$quantity:0,
                    'revision'=>1,'reviewer_id'=>$state==='pending'?null:$this->users['qms'],
                    'reviewed_at'=>$state==='pending'?null:$this->date($age).' 16:00:00','note'=>self::NOTE]);
                DB::table('progress_events')->insert(['progress_id'=>$entry,'actor_id'=>$engineer,'action'=>'submitted','revision'=>1,
                    'after_data'=>json_encode(['quantity'=>$quantity,'demo'=>true]),'note'=>self::NOTE,'created_at'=>$this->date($age).' 10:00:00']);
                if($state!=='pending')DB::table('progress_events')->insert(['progress_id'=>$entry,'actor_id'=>$this->users['qms'],
                    'action'=>$state,'revision'=>1,'after_data'=>json_encode(['state'=>$state,'approved_qty'=>$state==='approved'?$quantity:0]),
                    'note'=>self::NOTE,'created_at'=>$this->date($age).' 16:00:00']);
            }
        }
    }

    private function dailyWorkAndLabour(int $project,int $site,int $engineer,int $incharge): void
    {
        $work=[['Column reinforcement fixing','Steel/Reinforcement','Tower / structural floor',5.5],
            ['Slab shuttering and propping','Centering/Shuttering','Block A / work front',85],
            ['AAC partition wall construction','Masonry','Block B / internal walls',72],
            ['Water supply riser installation','Plumbing','Service shaft',42],
            ['Internal plaster and surface preparation','Plastering','Residential wing',110]];
        $labourCats=['Masonry','Centering/Shuttering','Plumbing','Other'];
        for($day=29;$day>=0;$day--){
            foreach($work as $i=>[$description,$category,$location,$quantity]){
                $status=($day+$i)%17===0?3:(($day+$i)%7===0?2:1);
                $this->row('daily_works','dwork',['dwork_date'=>$this->date($day),'dwork_project'=>$project,
                    'dwork_description'=>$description,'dwork_location'=>$location.' · Level '.(1+($day%8)),
                    'dwork_qty'=>round($quantity*(.8+(($day+$site)%5)/10),2),'dwork_category'=>$this->categories[$category],
                    'dwork_subcontractor'=>$this->subcontractors[$i],'dwork_incharge'=>$incharge,
                    'dwork_remarks'=>self::NOTE.($status===3?' Carry forward: work front clearance pending.':''),
                    'dwork_cforward'=>$status===3?1:0,'dwork_trash'=>1,'dwork_status'=>$status,'dwork_added_by'=>$engineer],$day);
            }
            foreach($day%5===0?[1,2]:[1] as $shift){
                $rows=[];$total=0;
                foreach($labourCats as $i=>$category){
                    $male=($shift===1?7:3)+(($day+$site+$i)%5);$female=$i===3?4+($day%3):($i===0?2:0);
                    $wage=[900,1050,1100,650][$i];$ot=$day%6===0?1.5:0;$otRate=round($wage/8*1.5,2);
                    $cost=WageCalculator::calculate($male,$female,(string)$wage,(string)$ot,(string)$otRate);
                    $total+=$cost['total'];$rows[]=[$category,$male,$female,$wage,$ot,$otRate,$cost['total']];
                }
                $tracker=$this->row('labour_trackers','ltracker',['ltracker_date'=>$this->date($day),'ltracker_project'=>$project,
                    'ltracker_subcontractor'=>$this->subcontractors[$site],'ltracker_incharge'=>$incharge,'ltracker_shift'=>$shift,
                    'ltracker_remarks'=>self::NOTE.($ot?' Sample overtime included.':''),'ltracker_in'=>$shift===1?'08:00:00':'20:00:00',
                    'ltracker_out'=>$shift===1?'17:00:00':'05:00:00','ltracker_thours'=>9,'ltracker_total'=>$total,'ltracker_trash'=>1],$day);
                foreach($rows as $i=>[$category,$male,$female,$wage,$ot,$otRate,$cost]){
                    $this->row('labour_workers','lworker',['lworker_tracker'=>$tracker,'lworker_category'=>$this->categories[$category],
                        'lworker_skill'=>$i===3?2:1,'lworker_male'=>$male,'lworker_female'=>$female,'lworker_wage'=>$wage,
                        'lworker_overtime_hours'=>$ot,'lworker_overtime_rate'=>$otRate,'lworker_total'=>$cost],$day);
                }
            }
        }
        // Payments use the same attendance account and remain below earned wages.
        foreach($labourCats as $category){
            $earned=(float)DB::table('labour_workers as w')->join('labour_trackers as t','t.ltracker_id','=','w.lworker_tracker')
                ->where('t.ltracker_project',$project)->where('w.lworker_category',$this->categories[$category])->sum('w.lworker_total');
            foreach([['advance',27,.08],['payment',14,.3],['payment',2,.35]] as [$type,$age,$fraction]){
                DB::table('labour_payments')->insert(['project_id'=>$project,'subcontractor_id'=>$this->subcontractors[$site],
                    'category_id'=>$this->categories[$category],'paid_on'=>$this->date($age),'type'=>$type,'amount'=>round($earned*$fraction,2),
                    'reference'=>'DEMO-'.strtoupper($type).'-'.$category.'-'.$site.'-'.$age,'notes'=>self::NOTE,
                    'submission_key'=>(string)Str::uuid(),'created_by'=>$this->users['accounts'],'created_at'=>$this->date($age).' 17:00:00']);
            }
        }
    }

    private function siteMaterials(int $project,float $scale,int $engineer): void
    {
        foreach($this->materials as $id=>$material){
            // Three sites receive 3.5 base units in total; the first master order already supplied four.
            $qty=round($material['base']*$scale,4);$unit=$this->units[$material['unit']];
            foreach([[29,.7],[12,.3]] as [$age,$fraction]){
                $part=round($qty*$fraction,4);$this->allocated[$id]+=$part;
                $this->row('assign_materials','amaterial',['amaterial_date'=>$this->date($age),'amaterial_project'=>$project,
                    'amaterial_category'=>$this->materialCategories[$material['category']],'amaterial_material'=>$id,
                    'amaterial_unit'=>$unit,'amaterial_qty'=>$part],$age);
            }
            $return=round($qty*.02,4);$this->returned[$id]+=$return;
            $this->row('return_materials','rmaterial',['rmaterial_date'=>$this->date(1),'rmaterial_project'=>$project,
                'rmaterial_category'=>$this->materialCategories[$material['category']],'rmaterial_material'=>$id,
                'rmaterial_unit'=>$unit,'rmaterial_qty'=>$return],1);
            foreach([27,22,17,10,5,0] as $age){
                DB::table('site_material_usage')->insert(['project_id'=>$project,'material_id'=>$id,'unit_id'=>$unit,
                    'used_on'=>$this->date($age),'quantity'=>round($qty*.12,4),'unit_rate'=>$material['rate'],'notes'=>self::NOTE,
                    'submission_key'=>(string)Str::uuid(),'created_by'=>$engineer,'created_at'=>$this->date($age).' 17:00:00']);
            }
        }
    }

    private function indents(int $project,int $site,int $engineer): void
    {
        $materials=array_values($this->materials);
        for($i=0;$i<20;$i++){
            $status=1+($i%4);$age=($i*3)%30;
            $indent=$this->row('indents','indent',['indent_date'=>$this->date($age),'indent_project'=>$project,
                'indent_urgency'=>1+($i%3),'indent_engineer'=>$engineer,'indent_notes'=>self::NOTE.' Material package '.($i+1),
                'indent_napproval'=>'Demo approval note: needed for the next planned work front. Compare delivery commitment and specification.','indent_status'=>$status,
                'indent_added_by'=>$engineer],$age);
            $totalQty=0;$referenceRate=0;
            for($j=0;$j<6;$j++){
                $m=$materials[($i*3+$j)%count($materials)];$qty=round($m['base']*.1,2);
                $itemStatus=$j===5&&$i%3===0?4:($status===3?2:($status===4?3:1));
                if($itemStatus!==4){$totalQty+=$qty;$referenceRate+=$qty*$m['rate'];}
                $this->row('indent_items','iitem',['iitem_indent'=>$indent,'iitem_item'=>$m['id'],
                    'iitem_category'=>$this->categories[['RCC/Concrete','Masonry','Electrical','Plumbing','Finishing','Other'][$j]],
                    'iitem_size'=>str_contains($m['name'],'TMT')?'12mm':(str_contains($m['name'],'pipe')?'25mm':'Standard'),
                    'iitem_qty'=>$qty,'iitem_unit'=>$this->units[$m['unit']],'iitem_status'=>$itemStatus],$age);
            }
            $quoteCount=$status===1?($i%2):3;
            for($q=0;$q<$quoteCount;$q++){
                $total=round($referenceRate*(1+$q*.045),2);
                $this->row('indent_quotations','iquote',['iquote_indent'=>$indent,'iquote_vendor'=>$this->vendors[($i+$q+$site)%count($this->vendors)],
                    'iquote_rate'=>round($total/max($totalQty,.01),2),'iquote_total'=>$total,'iquote_delivery'=>($q+2).' working days',
                    'iquote_notes'=>self::NOTE.' Package quotation; line specifications as requested.',
                    'iquote_status'=>$status===3&&$q===0?2:1],$age);
            }
        }
    }

    private function issues(int $project,int $site,int $engineer,int $incharge): void
    {
        $categories=DB::table('issue_category')->pluck('icategory_id','icategory_name');
        $snags=[['Honeycombing at column face','Quality'],['Missing edge protection at stair landing','Safety'],
            ['Sleeve location conflicts with beam','Design'],['Cement bags require dry storage','Materials'],
            ['Waterproofing corner treatment incomplete','Quality'],['Temporary cable crossing needs protection','Safety'],
            ['Tile joint alignment requires correction','Quality'],['Riser access opening differs from drawing','Design'],
            ['Scaffold inspection tag expired','Safety'],['Door frame plumb requires adjustment','Quality'],
            ['Aggregate segregation in stock bay','Materials'],['Work-front debris clearance pending','Other']];
        for($i=0;$i<36;$i++){
            [$title,$category]=$snags[$i%count($snags)];$status=1+($i%4);$age=($i*2)%30;
            $this->row('issues','issue',['issue_date'=>$this->date($age),'issue_project'=>$project,
                'issue_title'=>$title.' · Zone '.chr(65+$i%4),'issue_description'=>self::NOTE.' Location: Level '.(1+$i%8).'. Record corrective action and verify before closure.',
                'issue_category'=>$categories[$category],'issue_priority'=>1+($i%4),'issue_assign'=>$incharge,
                'issue_remarks'=>self::NOTE,'issue_sremarks'=>$status>=3?'Demo: corrective action completed and recorded for reinspection.':'Demo: awaiting assigned team follow-up.',
                'issue_status'=>$status,'issue_added_by'=>$engineer],$age);
        }
    }

    private function subcontractorLedger(int $project,int $site): void
    {
        foreach($this->subcontractors as $i=>$subcontractor){
            $workOrder=round((450000+$i*75000)*(1+$site*.25),2);
            foreach([[1,35,$workOrder,0,0],[4,30,0,0,$workOrder*.1],[2,20,0,$workOrder*.3,$workOrder*.2],
                [2,7,0,$workOrder*.25,$workOrder*.15],[5,1,0,0,$workOrder*.02]] as [$type,$age,$wo,$invoice,$paid]){
                $this->row('subcontractor_ledger','sledger',['sledger_subcontractor'=>$subcontractor,'sledger_project'=>$project,
                    'sledger_date'=>$this->date($age),'sledger_type'=>$type,'sledger_wpno'=>sprintf('DEMO-WO-%d-%02d',$site+1,$i+1),
                    'sledger_description'=>[1=>'Work package authorised',4=>'Mobilisation advance',2=>'Running account bill',5=>'Retention release'][$type],
                    'sledger_total'=>$wo,'sledger_invoice'=>$invoice,'sledger_paid'=>$paid,'sledger_remarks'=>self::NOTE],$age);
            }
        }
    }
}
