<?php
namespace App\Http\Controllers\User;

use App\Services\OperationsAccess;
use App\Services\SiteTransferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SiteTransferController extends OperationsPage
{
    public function index()
    {
        OperationsAccess::require('material_transfers');
        $site=$this->site();
        return view('user.operations.transfers',['set'=>'material_transfers',
            'transfers'=>DB::table('material_transfers as t')->leftJoin('materials as m','m.material_id','=','t.material_id')->leftJoin('units as u','u.unit_id','=','t.unit_id')
                ->where(fn($q)=>$q->where('t.from_project_id',$site)->orWhere('t.to_project_id',$site))->select('t.*','m.material_name','u.unit_name')->orderByDesc('t.id')->paginate(25),
            'projects'=>DB::table('projects')->where('project_trash',1)->orderBy('project_name')->get(),
            'materials'=>DB::table('materials as m')->join('units as u','u.unit_id','=','m.material_unit')->where('m.material_status',1)->select('m.*','u.unit_name')->orderBy('m.material_name')->get()]);
    }
    public function show(int $id)
    {
        OperationsAccess::require('material_transfers');
        $site=$this->site();
        $transfer=DB::table('material_transfers as t')->leftJoin('materials as m','m.material_id','=','t.material_id')->leftJoin('units as u','u.unit_id','=','t.unit_id')
            ->where('t.id',$id)->where(fn($q)=>$q->where('t.from_project_id',$site)->orWhere('t.to_project_id',$site))->select('t.*','m.material_name','u.unit_name')->firstOrFail();
        return view('user.operations.transfer',compact('transfer')+$this->history('transfer',$id)+['set'=>'material_transfers',
            'projects'=>DB::table('projects')->pluck('project_name','project_id'),
            'receipts'=>DB::table('transfer_receipts')->where('transfer_id',$id)->orderBy('id')->get()]);
    }
    public function dispatch(Request $request,SiteTransferService $service)
    {
        $id=$service->dispatch($request);
        return redirect()->route('user.transfer',['id'=>$id])->with('success','Dispatched once. Stock is in transit until the destination records receipt.');
    }
    public function receive(Request $request,int $id,SiteTransferService $service)
    {
        $service->receive($request,$id);
        return redirect()->route('user.transfer',['id'=>$id])->with('success','Receipt recorded once and destination stock updated.');
    }
}
