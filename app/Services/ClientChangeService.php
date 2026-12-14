<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientChangeService
{
    public function save(Request $request,?int $id=null): int
    {
        OperationsAccess::require('record_client_change');
        $data=$request->validate(['title'=>'required|string|max:200','description'=>'required|string|max:5000','location'=>'nullable|string|max:200',
            'requested_by'=>'required|string|max:160','requested_on'=>'required|date_format:Y-m-d|before_or_equal:today',
            'quantity'=>'required|numeric|min:0.0001|max:999999999|decimal:0,4','unit'=>'required|string|max:40|exists:units,unit_name',
            'revision'=>($id ? 'required' : 'nullable').'|integer|min:1','reason'=>($id ? 'required' : 'nullable').'|string|max:2000',
            'rate'=>OperationsAccess::finance() ? 'nullable|numeric|min:0|max:99999999|decimal:0,4' : 'prohibited']);
        $data['project_id']=app(ProjectContext::class)->id(); $data['id']=$id;
        return app(OperationsMutation::class)->run($request,'change.save',$data,function(OperationsFiles $files) use($request,$data,$id) {
            $before=$id ? DB::table('client_changes')->where('id',$id)->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail() : null;
            if ($before) { abort_unless($before->state==='proposed' && (int)$before->revision===(int)$data['revision'],409,'This change is already decided or has been edited. Reload before saving.'); }
            $values=$data; unset($values['id'],$values['reason']); $values['revision']=$before ? $before->revision+1 : 1;
            $values['updated_at']=now();
            if ($id) { DB::table('client_changes')->where('id',$id)->update($values); }
            else { $id=DB::table('client_changes')->insertGetId($values+['created_by'=>auth()->id(),'created_at'=>now()]); }
            $files->attach($request,'change',$id,$data['project_id']);
            OperationsMutation::event('change',$id,$data['project_id'],$before ? 'revised' : 'proposed',$before,$values,$data['reason']??null);
            return $id;
        });
    }

    public function decide(Request $request,int $id): int
    {
        OperationsAccess::require('review_client_change');
        $data=$request->validate(['decision'=>'required|in:approved,rejected','revision'=>'required|integer|min:1',
            'client_confirmation'=>'required_if:decision,approved|nullable|string|max:200',
            'rate'=>'required_if:decision,approved|nullable|numeric|min:0|max:99999999|decimal:0,4','decision_note'=>'required|string|max:2000']);
        $data+=['id'=>$id,'project_id'=>app(ProjectContext::class)->id()];
        return app(OperationsMutation::class)->run($request,'change.decide',$data,function(OperationsFiles $files) use($request,$data,$id) {
            DB::table('projects')->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $change=DB::table('client_changes')->where('id',$id)->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            abort_unless($change->state==='proposed' && (int)$change->revision===(int)$data['revision'],409,'This change is already decided or has been edited.');
            $values=['state'=>$data['decision'],'revision'=>$change->revision+1,'client_confirmation'=>$data['client_confirmation']??null,
                'decision_note'=>$data['decision_note'],'reviewed_by'=>auth()->id(),'reviewed_at'=>now(),'updated_at'=>now()];
            if ($data['decision']==='approved') {
                $amount=round((float)$change->quantity*(float)$data['rate'],2);
                abort_if($amount>999999999999.99,422,'The change estimate exceeds the supported amount.');
                $values['rate']=$data['rate'];
                $values['boq_id']=DB::table('project_boqs')->insertGetId(['pboq_project'=>$change->project_id,'pboq_item'=>$change->title,
                    'pboq_unit'=>$change->unit,'pboq_qty'=>$change->quantity,'pboq_rate'=>$data['rate'],'pboq_amount'=>$amount,
                    'pboq_remarks'=>'Client change #'.$id.'. '.$data['decision_note'],'pboq_extra'=>1,'pboq_added_on'=>now(),'pboq_updated_on'=>now(),
                    'pboq_added_by'=>auth()->id(),'pboq_updated_by'=>auth()->id(),'pboq_status'=>1],'pboq_id');
            }
            DB::table('client_changes')->where('id',$id)->update($values);
            $files->attach($request,'change',$id,$change->project_id);
            OperationsMutation::event('change',$id,$change->project_id,$data['decision'],$change,$values,$data['decision_note']);
            return $id;
        });
    }
}
