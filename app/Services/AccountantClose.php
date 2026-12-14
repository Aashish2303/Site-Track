<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Separate streams deliberately avoid adding labour payments into subcontract ledgers twice. */
class AccountantClose
{
    public function build(int $project,string $start,string $end): array
    {
        $tables=[];
        $tables['Labour balances']=['headings'=>['Subcontractor','Trade','Opening','Base wages','Overtime','Advances','Payments','Closing'], 'rows'=>[]];
        foreach(app(SiteReportService::class)->labour([$project],$start,$end) as $r) {
            $tables['Labour balances']['rows'][]=[$r['subcontractor'],$r['category'],$r['opening'],$r['base'],$r['overtime'],$r['advance'],$r['paid'],$r['balance']];
        }
        $tables['Transactions']=['headings'=>['Source','Record','Date','Party','Reference','Invoice or expense','Paid','Notes'], 'rows'=>[]];
        $rows=&$tables['Transactions']['rows']; $refs=[]; $exceptions=[]; $recordIds=['expense'=>[],'vendor_ledger'=>[],'subcontractor_ledger'=>[],'labour_payment'=>[]];
        $vendors=DB::table('vendors')->pluck('vendor_name','vendor_id'); $subs=DB::table('subcontractors')->pluck('subcontractor_name','subcontractor_id');
        foreach([['vendor_ledger','vledger','vledger_project','vledger_date','vledger_vendor','vledger_pono',$vendors],
            ['subcontractor_ledger','sledger','sledger_project','sledger_date','sledger_subcontractor','sledger_wpno',$subs]] as [$table,$p,$site,$date,$party,$ref,$names]) {
            foreach(DB::table($table)->where($site,$project)->where($p.'_status',1)->whereBetween($date,[$start,$end])->orderBy($p.'_id')->get() as $r) {
                $key=$p.'#'.$r->{$p.'_id'}; $recordIds[$table][]=$r->{$p.'_id'};
                $rows[]=[$table,$key,$r->$date,$names[$r->$party]??'Archived party',$r->$ref,(float)$r->{$p.'_invoice'},(float)$r->{$p.'_paid'},$r->{$p.'_remarks'}??''];
                $po=(float)($r->{$p== 'vledger' ? 'vledger_po_total' : 'sledger_total'});
                if (abs($po-(float)$r->{$p.'_invoice'})>0.009) { $exceptions[]=['record'=>$key,'issue'=>'Invoice differs from the recorded order value; check running-bill or advance classification.']; }
                if(trim($r->$ref)!=='') {$refs[strtolower(trim($r->$ref))][]=$key;}
            }
        }
        foreach(DB::table('labour_payments')->where('project_id',$project)->whereBetween('paid_on',[$start,$end])->orderBy('id')->get() as $r) {
            $recordIds['labour_payment'][]=$r->id; $key='labour#'.$r->id; $rows[]=['labour_'.$r->type,$key,$r->paid_on,$subs[$r->subcontractor_id]??'Archived subcontractor',$r->reference,0,(float)$r->amount,$r->notes??''];
            $refs[strtolower(trim($r->reference))][]=$key;
        }
        $expenses=DB::table('site_expenses')->where('project_id',$project)->whereBetween('spent_on',[$start,$end])->orderBy('id')->get();
        $recordIds['expense']=$expenses->pluck('id')->all();
        $files=DB::table('ops_files')->where('project_id',$project)->where(function($q) use($recordIds) {
            foreach($recordIds as $kind=>$ids) { $q->orWhere(fn($part)=>$part->where('resource',$kind)->whereIn('resource_id',$ids)); }
        })->orderBy('id')->get();
        foreach($expenses as $r) {
            $key='expense#'.$r->id; $rows[]=['site_expense',$key,$r->spent_on,$r->payee,$r->reference,(float)$r->amount,(float)$r->amount,$r->notes??''];
            $refs[strtolower(trim($r->reference))][]=$key;
            if (!$files->contains(fn($f)=>$f->resource==='expense' && (int)$f->resource_id===(int)$r->id)) { $exceptions[]=['record'=>$key,'issue'=>'Supporting receipt missing']; }
        }
        foreach($refs as $ref=>$records) { if(count($records)>1) { $exceptions[]=['record'=>implode(', ',$records),'issue'=>'Repeated reference '.$ref.'; confirm whether these are related records or a duplicate posting.']; } }
        unset($rows);
        $tables['Exceptions']=['headings'=>['Record','Review needed'],'rows'=>array_map(fn($e)=>[$e['record'],$e['issue']],$exceptions)];
        $tables['Attachments']=['headings'=>['Expense','File','Open in SiteTrack'],'rows'=>$files->map(fn($f)=>[$f->resource.'#'.$f->resource_id,$f->name,route('user.operations_file',['id'=>app(PublicReference::class)->encode('ops_files',$f->id)])])->all()];
        $tables['Measurement billing']=['headings'=>['Bill','State','Date','Gross','Retention','Deduction','Tax adjustment','Net'],'rows'=>[]];
        foreach(DB::table('ra_bills')->where('project_id',$project)->whereBetween('bill_date',[$start,$end])->orderBy('id')->get() as $r) {
            $tables['Measurement billing']['rows'][]=[$r->number,$r->state,$r->bill_date,(float)$r->gross,(float)$r->retention,(float)$r->deduction,(float)$r->tax,(float)$r->net];
        }
        $tables['Attendance detail']=['headings'=>['Attendance','Date','Subcontractor','Trade','Male','Female','Daily wage','OT hours','OT rate','Total'], 'rows'=>[]];
        foreach(DB::table('labour_trackers as t')->join('labour_workers as w','w.lworker_tracker','=','t.ltracker_id')->where('t.ltracker_project',$project)->where('t.ltracker_trash',1)->where('w.lworker_status',1)->whereBetween('t.ltracker_date',[$start,$end])->orderBy('w.lworker_id')->select('t.ltracker_id','t.ltracker_date','t.ltracker_subcontractor','w.*')->get() as $r) {
            $tables['Attendance detail']['rows'][]=[$r->ltracker_id,$r->ltracker_date,$subs[$r->ltracker_subcontractor]??'Archived party',$r->lworker_category,(int)$r->lworker_male,(int)$r->lworker_female,(float)$r->lworker_wage,(float)$r->lworker_overtime_hours,(float)$r->lworker_overtime_rate,(float)$r->lworker_total];
        }
        $stable=$tables; unset($stable['Attachments']);
        // URLs use session-specific opaque tokens; hash underlying files instead of generated links.
        $fingerprint=DayEndReview::fingerprint([$stable,$files->map(fn($f)=>[$f->id,$f->path,$f->created_at])->all()]);
        return compact('tables','exceptions','files','fingerprint','expenses');
    }
}
