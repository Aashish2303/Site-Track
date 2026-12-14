<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class WageStatement
{
    public function build(int $project,int $subcontractor,int $category,string $start,string $end): array
    {
        $summary=app(SiteReportService::class)->labour([$project],$start,$end,$category,$subcontractor)[0] ??
            ['opening'=>0,'base'=>0,'overtime'=>0,'advance'=>0,'paid'=>0,'balance'=>0,'attendance'=>0];
        $entries=[];
        $attendance=DB::table('labour_workers as w')->join('labour_trackers as t','t.ltracker_id','=','w.lworker_tracker')
            ->where('t.ltracker_project',$project)->where('t.ltracker_subcontractor',$subcontractor)->where('w.lworker_category',$category)
            ->where('t.ltracker_trash',1)->where('w.lworker_status',1)->whereBetween('t.ltracker_date',[$start,$end])->select('w.*','t.ltracker_date','t.ltracker_in','t.ltracker_out','t.ltracker_id')->get();
        foreach($attendance as $row) {
            $people=(int)$row->lworker_male+(int)$row->lworker_female;
            $entries[]=['date'=>$row->ltracker_date,'key'=>'a'.$row->lworker_id,'type'=>'Earned','reference'=>'Attendance #'.$row->ltracker_id,
                'explanation'=>$people.' workers × INR '.$row->lworker_wage.' + '.$people.' × '.$row->lworker_overtime_hours.' OT hours × INR '.$row->lworker_overtime_rate,
                'cents'=>(int)round($row->lworker_total*100),'tracker_id'=>$row->ltracker_id];
        }
        foreach(DB::table('labour_payments')->where('project_id',$project)->where('subcontractor_id',$subcontractor)->where('category_id',$category)->whereBetween('paid_on',[$start,$end])->get() as $p) {
            $entries[]=['date'=>$p->paid_on,'key'=>'p'.$p->id,'type'=>ucfirst($p->type),'reference'=>$p->reference,'explanation'=>$p->notes??'',
                'cents'=>-(int)round($p->amount*100),'tracker_id'=>null];
        }
        usort($entries,fn($a,$b)=>[$a['date'],$a['key']]<=>[$b['date'],$b['key']]);
        $balance=(int)round($summary['opening']*100);
        foreach($entries as &$entry) { $balance+=$entry['cents']; $entry['amount']=$entry['cents']/100; $entry['balance']=$balance/100; }
        unset($entry);
        $events=DB::table('attendance_events as e')->leftJoin('users as u','u.user_id','=','e.actor_id')
            ->where('e.project_id',$project)->select('e.*','u.user_name')->orderByDesc('e.id')->get()->filter(function($event) use($subcontractor,$category) {
                foreach([$event->before_data,$event->after_data] as $json) {
                    $data=json_decode($json??'null',true);
                    if ((int)($data['entry']['ltracker_subcontractor']??0)===$subcontractor && collect($data['workers']??[])->contains(fn($w)=>(int)$w['lworker_category']===$category)) { return true; }
                }
                return false;
            });
        return compact('summary','entries','events');
    }
}
