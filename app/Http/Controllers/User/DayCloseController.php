<?php
namespace App\Http\Controllers\User;

use App\Services\OperationsAccess;
use App\Services\OperationsMutation;
use App\Services\DayEndReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DayCloseController extends OperationsPage
{
    public function index(Request $request,DayEndReview $service)
    {
        OperationsAccess::require('day_close');
        $request->validate(['date'=>'nullable|date_format:Y-m-d|before_or_equal:today']);
        $date=$request->input('date',now()->toDateString()); $items=$service->exceptions($this->site(),$date);
        $fingerprint=DayEndReview::fingerprint($items);
        $reviews=DB::table('day_close_reviews as r')->leftJoin('users as u','u.user_id','=','r.created_by')->where('r.project_id',$this->site())
            ->where('r.review_date',$date)->select('r.*','u.user_name')->orderByDesc('r.id')->get();
        return view('user.operations.day-close',compact('date','items','fingerprint','reviews')+['set'=>'day_close']);
    }
    public function store(Request $request,DayEndReview $service)
    {
        OperationsAccess::require('record_day_close');
        $data=$request->validate(['review_date'=>'required|date_format:Y-m-d|before_or_equal:today','fingerprint'=>'required|string|size:64','note'=>'required|string|max:2000']);
        $data['project_id']=$this->site();
        app(OperationsMutation::class)->run($request,'day.review',$data,function() use($data,$service) {
            $items=$service->exceptions($data['project_id'],$data['review_date']);
            abort_unless(hash_equals(DayEndReview::fingerprint($items),$data['fingerprint']),409,'The exception list changed. Reload and review the new list.');
            return DB::table('day_close_reviews')->insertGetId($data+['exceptions'=>json_encode($items),'created_by'=>auth()->id(),'created_at'=>now()]);
        });
        return redirect()->route('user.day_close',['date'=>$data['review_date']])->with('success','Review recorded. Open exceptions remain visible until their source records are resolved.');
    }
}
