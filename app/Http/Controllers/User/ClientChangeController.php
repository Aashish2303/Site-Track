<?php
namespace App\Http\Controllers\User;

use App\Services\OperationsAccess;
use App\Services\ClientChangeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientChangeController extends OperationsPage
{
    public function index(Request $request)
    {
        OperationsAccess::require('client_changes');
        $request->validate(['state'=>'nullable|in:proposed,approved,rejected']);
        $changes=DB::table('client_changes')->where('project_id',$this->site());
        if($request->filled('state')) { $changes->where('state',$request->state); }
        return view('user.operations.changes',['set'=>'client_changes','changes'=>$changes->orderByDesc('id')->paginate(25)->withQueryString(),
            'units'=>DB::table('units')->where('unit_status',1)->orderBy('unit_name')->pluck('unit_name')]);
    }
    public function show(int $id)
    {
        OperationsAccess::require('client_changes');
        $change=DB::table('client_changes')->where('id',$id)->where('project_id',$this->site())->firstOrFail();
        return view('user.operations.change',compact('change')+$this->history('change',$id)+['set'=>'client_changes','units'=>DB::table('units')->where('unit_status',1)->orderBy('unit_name')->pluck('unit_name')]);
    }
    public function save(Request $request,ClientChangeService $service)
    {
        $id=$request->route('id');
        $id=$service->save($request,$id===null ? null : (int)$id);
        return redirect()->route('user.client_change',['id'=>$id])->with('success','Client request recorded. Proposed work is not approved for execution.');
    }
    public function decide(Request $request,int $id,ClientChangeService $service)
    {
        $service->decide($request,$id);
        return redirect()->route('user.client_change',['id'=>$id])->with('success','Decision recorded with its client confirmation. Approved scope is linked to an extra BOQ item.');
    }
}
