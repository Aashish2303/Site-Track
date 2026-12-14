<?php
namespace App\Http\Controllers\User;

use App\Services\DeliveryReceiptService;
use App\Services\OperationsSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryCaseController extends OperationsPage
{
    public function show(int $id)
    {
        abort_unless(app(OperationsSchema::class)->ready(),503);
        $case=DB::table('delivery_cases')->where('id',$id)->firstOrFail();
        $delivery=DB::table('order_delivery')->where('odelivery_id',$case->delivery_id)->firstOrFail();
        $order=DB::table('orders')->where('order_id',$case->order_id)->firstOrFail();
        return view('user.operations.delivery-case',compact('case','delivery','order')+$this->history('delivery_case',$id)+['set'=>'orders']);
    }
    public function acknowledge(Request $request,int $id,DeliveryReceiptService $service)
    {
        abort_unless(app(OperationsSchema::class)->ready(),503);
        $service->acknowledge($request,$id);
        return redirect()->route('user.delivery_case',['id'=>$id])->with('success','Supplier response recorded with its supporting evidence.');
    }
}
