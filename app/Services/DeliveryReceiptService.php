<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryReceiptService
{
    public function save(Request $request,int $orderId): int
    {
        abort_unless(app(RoleAccess::class)->allows('user.add_order_delivery'),403);
        abort_unless(app(OperationsSchema::class)->ready(),503);
        $data=$request->validate(['odelivery_date'=>'required|date_format:Y-m-d|before_or_equal:today','arrived_qty'=>'required|numeric|min:0.0001|max:999999999|decimal:0,4',
            'rejected_qty'=>'required|numeric|min:0|max:999999999|decimal:0,4','odelivery_dc'=>'required|string|max:120',
            'replacement_case_id'=>'nullable|integer|exists:delivery_cases,id','replacement_due'=>'nullable|date_format:Y-m-d|after_or_equal:odelivery_date',
            'notes'=>'nullable|string|max:2000']);
        $data['order_id']=$orderId;
        $accepted=round((float)$data['arrived_qty']-(float)$data['rejected_qty'],4);
        if ($accepted<0) { throw ValidationException::withMessages(['rejected_qty'=>'Rejected quantity cannot exceed the quantity that arrived.']); }
        if ((float)$data['rejected_qty']>0 && empty($data['notes'])) { throw ValidationException::withMessages(['notes'=>'Describe the damage or rejection.']); }
        return app(OperationsMutation::class)->run($request,'delivery.receive',$data,function(OperationsFiles $files) use ($request,$data,$accepted,$orderId) {
            $order=DB::table('orders')->where('order_id',$orderId)->where('order_status',1)->lockForUpdate()->firstOrFail();
            $material=DB::table('materials')->where('material_id',$order->order_material)->firstOrFail();
            if((int)$order->order_unit!==(int)$material->material_unit) { throw ValidationException::withMessages(['arrived_qty'=>'Order and stock units differ. Correct the order unit before receiving stock.']); }
            $received=(float)DB::table('order_delivery')->where('odelivery_order',$orderId)->where('odelivery_status',1)->sum('odelivery_qty');
            $pending=round((float)$order->order_qty-$received,4);
            if ($pending<=0 || (float)$data['arrived_qty']>$pending+0.00001) { throw ValidationException::withMessages(['arrived_qty'=>'This exceeds the remaining order quantity, or the order is already complete.']); }
            if (!empty($data['replacement_case_id'])) {
                $case=DB::table('delivery_cases')->where('id',$data['replacement_case_id'])->where('order_id',$orderId)->lockForUpdate()->firstOrFail();
                abort_if(DB::table('order_delivery')->where('odelivery_id',$case->delivery_id)->whereNotNull('replacement_case_id')->exists(),422,'Link replacements to the original rejected delivery.');
                if ($data['odelivery_date']<DB::table('order_delivery')->where('odelivery_id',$case->delivery_id)->value('odelivery_date')
                    || (float)$data['arrived_qty']>(float)$case->rejected_qty-(float)$case->replaced_qty+0.00001) {
                    throw ValidationException::withMessages(['replacement_case_id'=>'Check the replacement date and outstanding damaged quantity.']);
                }
            }
            $id=DB::table('order_delivery')->insertGetId(['odelivery_order'=>$orderId,'odelivery_date'=>$data['odelivery_date'],'odelivery_qty'=>$accepted,
                'odelivery_dc'=>$data['odelivery_dc'],'receipt_key'=>$request->submission_key,'replacement_case_id'=>$data['replacement_case_id']??null,
                'odelivery_added_on'=>now(),'odelivery_updated_on'=>now(),'odelivery_added_by'=>auth()->id(),'odelivery_updated_by'=>auth()->id(),'odelivery_status'=>1],'odelivery_id');
            if (isset($case)) { DB::table('delivery_cases')->where('id',$case->id)->update(['replaced_qty'=>(float)$case->replaced_qty+$accepted,'updated_at'=>now()]); }
            // Only accepted goods enter central stores. Damaged goods never inflate stock.
            $stock=DB::table('stocks')->where('stock_material',$order->order_material)->lockForUpdate()->first();
            if ($stock) { DB::table('stocks')->where('stock_id',$stock->stock_id)->update(['stock_qty'=>(float)$stock->stock_qty+$accepted,'stock_updated_on'=>now(),'stock_updated_by'=>auth()->id()]); }
            elseif ($accepted>0) { DB::table('stocks')->insert(['stock_material'=>$order->order_material,'stock_qty'=>$accepted,'stock_added_on'=>now(),'stock_updated_on'=>now(),
                'stock_added_by'=>auth()->id(),'stock_updated_by'=>auth()->id(),'stock_status'=>1]); }
            // Store an inspection for every new receipt, including fully accepted deliveries.
            $caseId=DB::table('delivery_cases')->insertGetId(['order_id'=>$orderId,'delivery_id'=>$id,'arrived_qty'=>$data['arrived_qty'],'rejected_qty'=>$data['rejected_qty'],
                'replacement_due'=>$data['replacement_due']??null,'notes'=>$data['notes']??null,'created_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now()]);
            $files->attach($request,'delivery_case',$caseId,null);
            OperationsMutation::event('delivery_case',$caseId,null,'inspected',null,$data+['accepted_qty'=>$accepted]);
            return $caseId;
        });
    }

    public function acknowledge(Request $request,int $id): int
    {
        abort_unless(app(RoleAccess::class)->allows('user.add_order_delivery'),403);
        $data=$request->validate(['supplier_status'=>'required|in:pending,acknowledged,disputed','supplier_contact'=>'required|string|max:160',
            'supplier_note'=>'required|string|max:2000','revision'=>'required|integer|min:1','replacement_due'=>'nullable|date_format:Y-m-d']);
        $data['id']=$id;
        return app(OperationsMutation::class)->run($request,'delivery.acknowledge',$data,function(OperationsFiles $files) use($request,$data,$id) {
            $case=DB::table('delivery_cases')->where('id',$id)->lockForUpdate()->firstOrFail();
            abort_unless((int)$case->revision===(int)$data['revision'],409,'This inspection changed. Reload before saving.');
            $update=$data; unset($update['id']); $update['revision']=$case->revision+1; $update['updated_at']=now();
            DB::table('delivery_cases')->where('id',$id)->update($update);
            $files->attach($request,'delivery_case',$id,null);
            OperationsMutation::event('delivery_case',$id,null,'supplier_response_recorded',$case,$update,$data['supplier_note']);
            return $id;
        });
    }
}
