<?php
namespace App\Http\Controllers\User;

use App\Services\OperationsAccess;
use App\Services\MeasurementBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MeasurementController extends OperationsPage
{
    public function index(Request $request)
    {
        OperationsAccess::require('measurements');
        $request->validate(['state'=>'nullable|in:pending,approved,rejected']);
        $measurements=DB::table('measurements')->where('project_id',$this->site());
        if($request->filled('state')) { $measurements->where('state',$request->state); }
        return view('user.operations.measurements',['set'=>'measurements','measurements'=>$measurements->orderByDesc('id')->paginate(25)->withQueryString(),
            'boqs'=>$this->boqs()]);
    }
    private function boqs() { return DB::table('project_boqs')->where('pboq_project',$this->site())->where('pboq_status',1)->orderBy('pboq_item')->get(); }
    public function show(int $id)
    {
        OperationsAccess::require('measurements');
        $measurement=DB::table('measurements')->where('id',$id)->where('project_id',$this->site())->firstOrFail();
        return view('user.operations.measurement',compact('measurement')+$this->history('measurement',$id)+['set'=>'measurements','boqs'=>$this->boqs(),
            'reserved'=>DB::table('ra_bill_measurements')->where('reserved_measurement_id',$id)->exists()]);
    }
    public function save(Request $request,MeasurementBook $service)
    {
        $id=$request->route('id');
        $id=$service->save($request,$id===null ? null : (int)$id);
        return redirect()->route('user.measurement',['id'=>$id])->with('success','Measurement saved for independent review. Billing and DPR quantities remain separate.');
    }
    public function review(Request $request,int $id,MeasurementBook $service)
    {
        $service->review($request,$id);
        return redirect()->route('user.measurement',['id'=>$id])->with('success','Measurement decision recorded.');
    }
}
