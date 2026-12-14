<?php
namespace App\Http\Controllers\User;

use App\Services\OperationsAccess;
use App\Services\SiteReportService;
use App\Services\WageStatement;
use App\Exports\OperationsWorkbook;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class WageStatementController extends OperationsPage
{
    public function index(Request $request,WageStatement $service)
    {
        OperationsAccess::require('wage_statement');
        $data=$request->validate(['start'=>'nullable|date_format:Y-m-d','end'=>'nullable|date_format:Y-m-d|after_or_equal:start',
            'subcontractor_id'=>'nullable|integer|exists:subcontractors,subcontractor_id','category_id'=>'nullable|integer|exists:category,category_id','format'=>'nullable|in:xlsx']);
        $start=$data['start']??now()->startOfWeek()->toDateString(); $end=$data['end']??CarbonImmutable::parse($start)->endOfWeek()->toDateString();
        abort_if($end<$start || CarbonImmutable::parse($start)->diffInDays($end)>366,422,'Choose a range of at most one year.');
        $statement=$request->filled('subcontractor_id') && $request->filled('category_id')
            ? $service->build($this->site(),(int)$data['subcontractor_id'],(int)$data['category_id'],$start,$end) : null;
        if ($request->format==='xlsx') {
            abort_unless($statement,422,'Choose a subcontractor and work category before exporting a statement.');
            $s=$statement['summary'];
            $tables=['Balance explanation'=>['headings'=>['Opening','Base wages','Overtime','Advances','Payments','Closing'], 'rows'=>[[$s['opening'],$s['base'],$s['overtime'],$s['advance'],$s['paid'],$s['balance']]]],
                'Transactions'=>['headings'=>['Date','Type','Reference','Calculation or note','Movement','Running balance'], 'rows'=>array_map(fn($e)=>[$e['date'],$e['type'],$e['reference'],$e['explanation'],$e['amount'],$e['balance']],$statement['entries'])],
                'Correction history'=>['headings'=>['Recorded at','Attendance','Revision','Actor','Reason','Before','After'], 'rows'=>$statement['events']->map(fn($e)=>[$e->created_at,$e->tracker_id,$e->revision,$e->user_name,$e->reason,$e->before_data,$e->after_data])->all()]];
            return Excel::download(new OperationsWorkbook($tables),'wage-statement-'.$start.'.xlsx');
        }
        return view('user.operations.wages',compact('start','end','statement')+['set'=>'wage_statement',
            'subcontractors'=>DB::table('subcontractors')->orderBy('subcontractor_name')->get(),'categories'=>DB::table('category')->orderBy('category_name')->get(),
            'rows'=>app(SiteReportService::class)->labour([$this->site()],$start,$end)]);
    }
}
