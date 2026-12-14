<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RunningAccountBill
{
    public function create(Request $request): int
    {
        OperationsAccess::require('create_ra_bill');
        $data=$request->validate(['number'=>'required|string|max:80','bill_date'=>'required|date_format:Y-m-d|before_or_equal:today',
            'retention'=>'required|numeric|min:0|max:999999999|decimal:0,2','deduction'=>'required|numeric|min:0|max:999999999|decimal:0,2',
            'tax'=>'required|numeric|min:0|max:999999999|decimal:0,2','adjustment_note'=>'required|string|max:2000']);
        $data['project_id']=app(ProjectContext::class)->id();
        return app(OperationsMutation::class)->run($request,'bill.create',$data,function() use($data) {
            DB::table('projects')->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            if (DB::table('ra_bills')->where('project_id',$data['project_id'])->where('state','draft')->exists()) { throw ValidationException::withMessages(['number'=>'Review or void the existing draft before preparing another bill for this project.']); }
            if (DB::table('ra_bills')->where('project_id',$data['project_id'])->where('number',$data['number'])->exists()) { throw ValidationException::withMessages(['number'=>'This bill number has already been used.']); }
            $last=DB::table('ra_bills')->where('project_id',$data['project_id'])->where('state','issued')->max('bill_date');
            if ($last && $data['bill_date']<$last) { throw ValidationException::withMessages(['bill_date'=>'A running bill cannot precede the previous issued bill.']); }
            $measurements=DB::table('measurements')->where('project_id',$data['project_id'])->where('state','approved')->where('measured_on','<=',$data['bill_date'])
                ->whereNotIn('id',DB::table('ra_bill_measurements')->whereNotNull('reserved_measurement_id')->select('measurement_id'))->orderBy('id')->get();
            if ($measurements->isEmpty()) { throw ValidationException::withMessages(['number'=>'There are no approved, unbilled measurements through this date.']); }
            $lines=[]; $grossCents=0;
            foreach($measurements->groupBy('boq_id') as $boqId=>$group) {
                $boq=DB::table('project_boqs')->where('pboq_id',$boqId)->where('pboq_project',$data['project_id'])->firstOrFail();
                $previous=(float)DB::table('ra_bill_lines as l')->join('ra_bills as b','b.id','=','l.bill_id')
                    ->where('b.project_id',$data['project_id'])->where('b.state','issued')->where('l.boq_id',$boqId)->sum('l.current_qty');
                $current=round((float)$group->sum('quantity'),4);
                if ($previous+$current>(float)$boq->pboq_qty+0.00001 || !is_numeric($boq->pboq_rate) || (float)$boq->pboq_rate<0) {
                    throw ValidationException::withMessages(['number'=>'Check the approved quantity and BOQ rate before preparing this bill.']);
                }
                $cents=(int)round($current*(float)$boq->pboq_rate*100); $grossCents+=$cents;
                $lines[]=['boq_id'=>$boqId,'description'=>$boq->pboq_item,'unit'=>$boq->pboq_unit,'previous_qty'=>$previous,'current_qty'=>$current,'rate'=>$boq->pboq_rate,'amount'=>$cents/100];
            }
            $netCents=$grossCents-(int)round($data['retention']*100)-(int)round($data['deduction']*100)+(int)round($data['tax']*100);
            if ($netCents<0 || max($grossCents,$netCents)>99999999999999) { throw ValidationException::withMessages(['deduction'=>'Check the adjustments; the net bill must be non-negative and within the supported amount.']); }
            $id=DB::table('ra_bills')->insertGetId($data+['gross'=>$grossCents/100,'net'=>$netCents/100,'created_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now()]);
            foreach($lines as $line) { DB::table('ra_bill_lines')->insert($line+['bill_id'=>$id]); }
            foreach($measurements as $m) { DB::table('ra_bill_measurements')->insert(['bill_id'=>$id,'measurement_id'=>$m->id,'reserved_measurement_id'=>$m->id,'revision'=>$m->revision]); }
            OperationsMutation::event('bill',$id,$data['project_id'],'drafted',null,['bill'=>$data,'lines'=>$lines,'measurement_ids'=>$measurements->pluck('id')->all()]);
            return $id;
        });
    }

    public function decide(Request $request,int $id): int
    {
        OperationsAccess::require('issue_ra_bill');
        $data=$request->validate(['decision'=>'required|in:issued,void','note'=>'required|string|max:2000']);
        $data+=['id'=>$id,'project_id'=>app(ProjectContext::class)->id()];
        return app(OperationsMutation::class)->run($request,'bill.decide',$data,function() use($data,$id) {
            DB::table('projects')->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $bill=DB::table('ra_bills')->where('id',$id)->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            abort_unless($bill->state==='draft',409,'Only a draft bill can be approved or voided.');
            if ($data['decision']==='issued') {
                abort_if((int)$bill->created_by===(int)auth()->id(),403,'Another authorised user must approve this bill.');
                foreach(DB::table('ra_bill_measurements')->where('bill_id',$id)->get() as $link) {
                    $m=DB::table('measurements')->where('id',$link->measurement_id)->where('state','approved')->firstOrFail();
                    abort_unless((int)$m->revision===(int)$link->revision,409,'A source measurement changed. Void and recreate the draft.');
                }
            } else { DB::table('ra_bill_measurements')->where('bill_id',$id)->update(['reserved_measurement_id'=>null]); }
            DB::table('ra_bills')->where('id',$id)->update(['state'=>$data['decision'],'issued_by'=>auth()->id(),'issued_at'=>now(),'updated_at'=>now()]);
            OperationsMutation::event('bill',$id,$bill->project_id,$data['decision'],$bill,['state'=>$data['decision']],$data['note']);
            return $id;
        });
    }
}
