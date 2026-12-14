<?php
namespace App\Http\Controllers\User;

use App\Exports\OperationsWorkbook;
use App\Services\OperationsAccess;
use App\Services\RunningAccountBill;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class RaBillController extends OperationsPage
{
    public function index()
    {
        OperationsAccess::require('ra_bills');
        return view('user.operations.bills',['set'=>'ra_bills','bills'=>DB::table('ra_bills')->where('project_id',$this->site())->orderByDesc('id')->paginate(25)]);
    }
    public function show(Request $request,int $id)
    {
        OperationsAccess::require('ra_bills');
        $request->validate(['format'=>'nullable|in:xlsx,pdf']);
        $bill=DB::table('ra_bills')->where('id',$id)->where('project_id',$this->site())->firstOrFail();
        $lines=DB::table('ra_bill_lines')->where('bill_id',$id)->orderBy('id')->get();
        $measurements=DB::table('ra_bill_measurements as l')->join('measurements as m','m.id','=','l.measurement_id')->where('l.bill_id',$id)->select('m.*','l.revision as billed_revision')->get();
        $data=compact('bill','lines','measurements')+$this->history('bill',$id)+['set'=>'ra_bills','project'=>app(\App\Services\ProjectContext::class)->project];
        if($request->format==='pdf') {
            $options=new Options; $options->set('isRemoteEnabled',false); $options->set('isPhpEnabled',false); $options->set('defaultFont','DejaVu Sans');
            $pdf=new Dompdf($options); $pdf->setPaper('A4','landscape'); $pdf->loadHtml(view('user.operations.bill-pdf',$data)->render()); $pdf->render();
            return response($pdf->output(),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="ra-bill-'.$id.'.pdf"']);
        }
        if($request->format==='xlsx') {
            $tables=['Bill lines'=>['headings'=>['Item','Unit','Previous quantity','Current quantity','Cumulative quantity','Rate','Current amount'],
                'rows'=>$lines->map(fn($l)=>[$l->description,$l->unit,(float)$l->previous_qty,(float)$l->current_qty,(float)$l->previous_qty+(float)$l->current_qty,(float)$l->rate,(float)$l->amount])->all()],
                'Bill summary'=>['headings'=>['Bill','State','Date','Project','Gross','Retention','Deduction','Tax adjustment','Net','Adjustment basis'],
                    'rows'=>[[$bill->number,$bill->state,$bill->bill_date,$data['project']->project_name,(float)$bill->gross,(float)$bill->retention,(float)$bill->deduction,(float)$bill->tax,(float)$bill->net,$bill->adjustment_note]]],
                'Source measurements'=>['headings'=>['Measurement','Revision','Date','Location','Quantity','Unit','Reviewed by'],
                    'rows'=>$measurements->map(fn($m)=>[$m->id,$m->billed_revision,$m->measured_on,$m->location,(float)$m->quantity,$m->unit,$m->reviewed_by])->all()]];
            return Excel::download(new OperationsWorkbook($tables),'ra-bill-'.$id.'.xlsx');
        }
        return view('user.operations.bill',$data);
    }
    public function create(Request $request,RunningAccountBill $service)
    {
        $id=$service->create($request);
        return redirect()->route('user.ra_bill',['id'=>$id])->with('success','Draft prepared from approved, unbilled measurements. Another authorised user must approve it.');
    }
    public function decide(Request $request,int $id,RunningAccountBill $service)
    {
        $service->decide($request,$id);
        return redirect()->route('user.ra_bill',['id'=>$id])->with('success','Bill decision recorded.');
    }
}
