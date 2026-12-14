<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class DayEndReview
{
    public function exceptions(int $project,string $date): array
    {
        $items=[];
        $add=function($kind,$label,$count,$route) use(&$items) { if($count>0) { $items[]=['kind'=>$kind,'label'=>$label,'count'=>$count,'route'=>$route]; } };
        if (app(RoleAccess::class)->allows('user.labour_trackers')) {
            $count=DB::table('labour_trackers')->where('ltracker_project',$project)->where('ltracker_date',$date)->where('ltracker_trash',1)->count();
            $add('attendance','No attendance recorded. Confirm whether this was a working day.',$count===0 ? 1 : 0,'user.labour_trackers');
        }
        if (app(RoleAccess::class)->allows('user.daily_works')) {
            $add('carry_forward','Delayed or carry-forward work still open',DB::table('daily_works')->where('dwork_project',$project)->where('dwork_date','<=',$date)
                ->where('dwork_trash',1)->whereIn('dwork_status',[2,3,5])->where(function($q){$q->where('dwork_cforward',1)->orWhere('dwork_status',3);})->count(),'user.daily_works');
        }
        if (app(RoleAccess::class)->allows('user.daily_progress')) {
            $add('unverified_progress','Progress entries still awaiting verification',DB::table('progress_reviews as r')->join('daily_progress as d','d.dprogress_id','=','r.progress_id')
                ->where('d.dprogress_project',$project)->where('d.dprogress_date','<=',$date)->where('d.dprogress_trash',1)->where('r.state','pending')->count(),'user.daily_progress');
        }
        if (OperationsAccess::can('material_transfers')) {
            $add('transfer','Transfers dispatched to this site but not fully received',DB::table('material_transfers')->where('to_project_id',$project)->where('dispatched_on','<=',$date)->where('status','in_transit')->count(),'user.material_transfers');
        }
        if (OperationsAccess::can('client_changes')) { $add('change','Client changes awaiting a recorded decision',DB::table('client_changes')->where('project_id',$project)->where('requested_on','<=',$date)->where('state','proposed')->count(),'user.client_changes'); }
        if (OperationsAccess::can('measurements')) { $add('measurement','Measurements awaiting independent review',DB::table('measurements')->where('project_id',$project)->where('measured_on','<=',$date)->where('state','pending')->count(),'user.measurements'); }
        if (OperationsAccess::can('accountant_close')) {
            $missing=DB::table('site_expenses')->where('project_id',$project)->where('spent_on','<=',$date)
                ->whereNotIn('id',DB::table('ops_files')->where('resource','expense')->select('resource_id'))->count();
            $add('receipt','Expenses without supporting receipts',$missing,'user.accountant_close');
        }
        return $items;
    }

    public static function fingerprint(mixed $data): string { return hash('sha256',json_encode($data,JSON_PRESERVE_ZERO_FRACTION)); }
}
