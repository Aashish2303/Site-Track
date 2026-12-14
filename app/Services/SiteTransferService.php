<?php
namespace App\Services;

use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SiteTransferService
{
    private function lockSites(array $ids): void
    {
        // Same lock order for dispatch and receipt; central stores are never touched.
        $ids=array_unique($ids); sort($ids);
        foreach($ids as $id) { DB::table('projects')->where('project_id',$id)->where('project_trash',1)->lockForUpdate()->firstOrFail(); }
    }

    public function dispatch(Request $request): int
    {
        OperationsAccess::require('dispatch_transfer');
        $data=$request->validate(['to_project_id'=>'required|integer|exists:projects,project_id','material_id'=>'required|integer|exists:materials,material_id',
            'dispatched_on'=>'required|date_format:Y-m-d|before_or_equal:today','quantity'=>'required|numeric|min:0.0001|max:999999999|decimal:0,4',
            'reference'=>'required|string|max:120','notes'=>'nullable|string|max:2000']);
        $data['from_project_id']=app(ProjectContext::class)->id();
        if ($data['from_project_id']==$data['to_project_id']) { throw ValidationException::withMessages(['to_project_id'=>'Choose a different receiving site.']); }
        return app(OperationsMutation::class)->run($request,'transfer.dispatch',$data,function (OperationsFiles $files) use ($request,$data) {
            $this->lockSites([$data['from_project_id'],(int)$data['to_project_id']]);
            $material=Material::findOrFail($data['material_id']);
            $available=app(SiteInventory::class)->minimumAvailable($data['from_project_id'],$material->material_id,$material->material_unit,$data['dispatched_on']);
            if ((float)$data['quantity']>$available+0.00001) { throw ValidationException::withMessages(['quantity'=>'The transfer exceeds available stock on this date or a later recorded movement.']); }
            $id=DB::table('material_transfers')->insertGetId($data+['unit_id'=>$material->material_unit,'created_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now()]);
            DB::table('site_material_movements')->insert(['project_id'=>$data['from_project_id'],'material_id'=>$material->material_id,'unit_id'=>$material->material_unit,
                'movement_date'=>$data['dispatched_on'],'quantity'=>-(float)$data['quantity'],'kind'=>'transfer_out','transfer_id'=>$id,'created_by'=>auth()->id(),'created_at'=>now()]);
            $files->attach($request,'transfer',$id,$data['from_project_id']);
            OperationsMutation::event('transfer',$id,$data['from_project_id'],'dispatched',null,$data);
            return $id;
        });
    }

    public function receive(Request $request,int $id): int
    {
        OperationsAccess::require('receive_transfer');
        $data=$request->validate(['received_on'=>'required|date_format:Y-m-d|before_or_equal:today','quantity'=>'required|numeric|min:0.0001|max:999999999|decimal:0,4','notes'=>'nullable|string|max:2000']);
        $data+=['transfer_id'=>$id,'project_id'=>app(ProjectContext::class)->id()];
        return app(OperationsMutation::class)->run($request,'transfer.receive',$data,function(OperationsFiles $files) use ($request,$data,$id) {
            $t=DB::table('material_transfers')->where('id',$id)->where('to_project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $this->lockSites([(int)$t->from_project_id,(int)$t->to_project_id]);
            if ($data['received_on']<$t->dispatched_on || (float)$data['quantity']>(float)$t->quantity-(float)$t->received_qty+0.00001) {
                throw ValidationException::withMessages(['quantity'=>'Check the dispatch date and remaining in-transit quantity.']);
            }
            $receipt=DB::table('transfer_receipts')->insertGetId($data+['created_by'=>auth()->id(),'created_at'=>now()]);
            $received=round((float)$t->received_qty+(float)$data['quantity'],4);
            DB::table('material_transfers')->where('id',$id)->update(['received_qty'=>$received,'status'=>$received>=(float)$t->quantity ? 'received' : 'in_transit','updated_at'=>now()]);
            DB::table('site_material_movements')->insert(['project_id'=>$t->to_project_id,'material_id'=>$t->material_id,'unit_id'=>$t->unit_id,
                'movement_date'=>$data['received_on'],'quantity'=>$data['quantity'],'kind'=>'transfer_in','transfer_id'=>$id,'receipt_id'=>$receipt,'created_by'=>auth()->id(),'created_at'=>now()]);
            $files->attach($request,'transfer',$id,(int)$t->to_project_id);
            OperationsMutation::event('transfer',$id,(int)$t->to_project_id,'received',$t,$data);
            return $id;
        });
    }
}
