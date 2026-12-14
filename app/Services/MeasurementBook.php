<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeasurementBook
{
    public function save(Request $request,?int $id=null): int
    {
        OperationsAccess::require('record_measurement');
        $data=$request->validate(['boq_id'=>'required|integer|exists:project_boqs,pboq_id','measured_on'=>'required|date_format:Y-m-d|before_or_equal:today',
            'description'=>'required|string|max:200','location'=>'required|string|max:200','method'=>'required|in:direct,count,length,area,volume',
            'count'=>'required|numeric|min:0.0001|max:999999|decimal:0,4','length'=>'nullable|numeric|min:0.0001|max:999999|decimal:0,4',
            'width'=>'nullable|numeric|min:0.0001|max:999999|decimal:0,4','height'=>'nullable|numeric|min:0.0001|max:999999|decimal:0,4',
            'quantity'=>'required_if:method,direct|nullable|numeric|min:0.0001|max:999999999|decimal:0,4',
            'notes'=>'nullable|string|max:2000','revision'=>($id ? 'required' : 'nullable').'|integer|min:1',
            'reason'=>($id ? 'required' : 'nullable').'|string|max:2000']);
        $data+=['project_id'=>app(ProjectContext::class)->id(),'id'=>$id];
        return app(OperationsMutation::class)->run($request,'measurement.save',$data,function(OperationsFiles $files) use($request,$data,$id) {
            DB::table('projects')->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $boq=DB::table('project_boqs')->where('pboq_id',$data['boq_id'])->where('pboq_project',$data['project_id'])->where('pboq_status',1)->firstOrFail();
            $old=$id ? DB::table('measurements')->where('id',$id)->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail() : null;
            if ($old) {
                abort_unless((int)$old->revision===(int)$data['revision'],409,'This measurement changed. Reload it.');
                abort_if(DB::table('ra_bill_measurements')->where('reserved_measurement_id',$id)->exists(),409,'A bill reserves this measurement. Void its draft before correcting it; issued measurements are immutable.');
            }
            $unit=strtolower(trim($boq->pboq_unit));
            $units=['count'=>['nos','set','pair'],'length'=>['rmt','rft','m','feet'],'area'=>['sqm','sqft','m2','m²'], 'volume'=>['cum','m3','m³']];
            if ($data['method']!=='direct' && !in_array($unit,$units[$data['method']],true)) {
                throw ValidationException::withMessages(['method'=>'This calculation does not match the BOQ unit. Choose direct quantity and explain the measurement.']);
            }
            $qty=(float)$data['count'];
            $dimensions=match($data['method']) { 'length'=>['length'], 'area'=>['length','width'], 'volume'=>['length','width','height'], default=>[] };
            foreach($dimensions as $dimension) {
                if (empty($data[$dimension])) { throw ValidationException::withMessages([$dimension=>'Enter this dimension.']); }
                $qty*=(float)$data[$dimension];
            }
            if ($data['method']==='direct') {
                if (empty($data['notes'])) { throw ValidationException::withMessages(['notes'=>'Explain how the direct quantity was measured.']); }
                $qty=(float)$data['quantity'];
            }
            $qty=round($qty,4);
            if ($qty<=0 || $qty>999999999) { throw ValidationException::withMessages(['quantity'=>'The calculated quantity is outside the supported range.']); }
            $values=$data; unset($values['id'],$values['reason']);
            $values=array_replace($values,['unit'=>$boq->pboq_unit,'quantity'=>$qty,'revision'=>$old ? $old->revision+1 : 1,'state'=>'pending',
                'reviewed_by'=>null,'reviewed_at'=>null,'review_note'=>null,'updated_at'=>now()]);
            if ($id) { DB::table('measurements')->where('id',$id)->update($values); }
            else { $id=DB::table('measurements')->insertGetId($values+['created_by'=>auth()->id(),'created_at'=>now()]); }
            $files->attach($request,'measurement',$id,$data['project_id']);
            OperationsMutation::event('measurement',$id,$data['project_id'],$old ? 'corrected' : 'submitted',$old,$values,$data['reason']??null);
            return $id;
        });
    }

    public function review(Request $request,int $id): int
    {
        OperationsAccess::require('approve_measurement');
        $data=$request->validate(['decision'=>'required|in:approved,rejected','revision'=>'required|integer|min:1','review_note'=>'required|string|max:2000']);
        $data+=['id'=>$id,'project_id'=>app(ProjectContext::class)->id()];
        return app(OperationsMutation::class)->run($request,'measurement.review',$data,function() use($data,$id) {
            DB::table('projects')->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $m=DB::table('measurements')->where('id',$id)->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $latest=DB::table('ops_events')->where('resource','measurement')->where('resource_id',$id)->whereIn('action',['submitted','corrected'])->orderByDesc('id')->first();
            abort_if((int)$m->created_by===(int)auth()->id() || (int)($latest->actor_id??0)===(int)auth()->id(),403,'Another authorised user must verify this measurement.');
            abort_unless($m->state==='pending' && (int)$m->revision===(int)$data['revision'],409,'This measurement is already reviewed or changed.');
            if ($data['decision']==='approved') {
                $boq=DB::table('project_boqs')->where('pboq_id',$m->boq_id)->where('pboq_project',$m->project_id)->lockForUpdate()->firstOrFail();
                $approved=(float)DB::table('measurements')->where('project_id',$m->project_id)->where('boq_id',$m->boq_id)->where('state','approved')->sum('quantity');
                if ($approved+(float)$m->quantity>(float)$boq->pboq_qty+0.00001) { throw ValidationException::withMessages(['decision'=>'This exceeds BOQ quantity. Record and approve the client variation before measuring extra scope.']); }
            }
            $values=['state'=>$data['decision'],'reviewed_by'=>auth()->id(),'reviewed_at'=>now(),'review_note'=>$data['review_note'],'updated_at'=>now()];
            DB::table('measurements')->where('id',$id)->update($values);
            OperationsMutation::event('measurement',$id,$m->project_id,$data['decision'],$m,$values,$data['review_note']);
            return $id;
        });
    }
}
