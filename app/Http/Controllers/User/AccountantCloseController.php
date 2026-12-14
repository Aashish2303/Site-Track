<?php
namespace App\Http\Controllers\User;

use App\Exports\OperationsWorkbook;
use App\Services\OperationsAccess;
use App\Services\OperationsMutation;
use App\Services\OperationsFiles;
use App\Services\AccountantClose;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use ZipArchive;

class AccountantCloseController extends OperationsPage
{
    public function index(Request $request,AccountantClose $service)
    {
        OperationsAccess::require('accountant_close');
        $request->validate(['week'=>'nullable|date_format:Y-m-d','format'=>'nullable|in:xlsx,zip']);
        $start=CarbonImmutable::parse($request->input('week',now()->toDateString()))->startOfWeek()->toDateString();
        $end=CarbonImmutable::parse($start)->endOfWeek()->toDateString();
        $data=$service->build($this->site(),$start,$end);
        if($request->format==='xlsx') { return Excel::download(new OperationsWorkbook($data['tables']),'accounts-'.$start.'.xlsx'); }
        if($request->format==='zip') {
            $files=$data['files']; abort_if($files->count()>100,422,'This pack exceeds 100 attachments. Download the workbook and individual evidence instead.');
            $size=0; foreach($files as $file) { abort_unless(Storage::disk('evidence')->exists($file->path),409,'A supporting file is unavailable. Restore it before exporting this pack.'); $size+=Storage::disk('evidence')->size($file->path); }
            abort_if($size>50*1024*1024,422,'This pack exceeds 50 MB. Download the workbook and individual evidence instead.');
            $directory=storage_path('app/private/operations-exports'); if(!is_dir($directory)) { mkdir($directory,0700,true); }
            $path=$directory.'/'.Str::uuid().'.zip';
            try {
                $zip=new ZipArchive; abort_unless($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,500);
                $zip->addFromString('accounts-'.$start.'.xlsx',Excel::raw(new OperationsWorkbook($data['tables']),\Maatwebsite\Excel\Excel::XLSX));
                $zip->addFromString('READ-ME.txt',"Project: ".app(\App\Services\ProjectContext::class)->project->project_name."\nPeriod: $start to $end\nReview fingerprint: ".$data['fingerprint']."\nSeparate ledgers may describe related transactions. Do not add all paid columns together. RA bills are reviewable statements, not statutory tax invoices. Review all exceptions before settlement.\n");
                foreach($files as $file) { $zip->addFile(Storage::disk('evidence')->path($file->path),'evidence/'.$file->resource.'-'.$file->resource_id.'/'.$file->id.'-'.$file->name); }
                $zip->close(); chmod($path,0600);
                return response()->download($path,'accounts-'.$start.'.zip',['Cache-Control'=>'private, no-store'])->deleteFileAfterSend(true);
            } catch(\Throwable $e) { if(file_exists($path)) { unlink($path); } throw $e; }
        }
        $reviews=DB::table('accountant_reviews as r')->leftJoin('users as u','u.user_id','=','r.created_by')->where('r.project_id',$this->site())->where('r.week_start',$start)->select('r.*','u.user_name')->orderByDesc('r.id')->get();
        return view('user.operations.accounts',$data+compact('start','end','reviews')+['set'=>'accountant_close']);
    }
    public function review(Request $request,AccountantClose $service)
    {
        OperationsAccess::require('close_accountant_week');
        $data=$request->validate(['week_start'=>'required|date_format:Y-m-d','fingerprint'=>'required|string|size:64','note'=>'required|string|max:2000']);
        $data['week_start']=CarbonImmutable::parse($data['week_start'])->startOfWeek()->toDateString(); $data['project_id']=$this->site();
        app(OperationsMutation::class)->run($request,'accounts.review',$data,function() use($data,$service) {
            DB::table('projects')->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $pack=$service->build($data['project_id'],$data['week_start'],CarbonImmutable::parse($data['week_start'])->endOfWeek()->toDateString());
            abort_unless(hash_equals($pack['fingerprint'],$data['fingerprint']),409,'Records changed after this review opened. Reload before signing off.');
            return DB::table('accountant_reviews')->insertGetId($data+['snapshot'=>json_encode($pack['tables']),'created_by'=>auth()->id(),'created_at'=>now()]);
        });
        return redirect()->route('user.accountant_close',['week'=>$data['week_start']])->with('success','Weekly review recorded. Later changes will mark this review as out of date.');
    }
    public function expense(Request $request)
    {
        OperationsAccess::require('close_accountant_week');
        $data=$request->validate(['spent_on'=>'required|date_format:Y-m-d|before_or_equal:today','payee'=>'required|string|max:160','category'=>'required|string|max:80',
            'reference'=>'required|string|max:120','amount'=>'required|numeric|min:0.01|max:999999999|decimal:0,2','notes'=>'nullable|string|max:2000']);
        $data['project_id']=$this->site();
        app(OperationsMutation::class)->run($request,'expense.record',$data,function(OperationsFiles $files) use($request,$data) {
            DB::table('projects')->where('project_id',$data['project_id'])->lockForUpdate()->firstOrFail();
            $id=DB::table('site_expenses')->insertGetId($data+['created_by'=>auth()->id(),'created_at'=>now()]);
            $files->attach($request,'expense',$id,$data['project_id']); OperationsMutation::event('expense',$id,$data['project_id'],'recorded',null,$data); return $id;
        });
        return redirect()->route('user.accountant_close',['week'=>$data['spent_on']])->with('success','Site expense recorded once. Missing receipts remain on the review list.');
    }
    public function attachment(Request $request)
    {
        OperationsAccess::require('close_accountant_week');
        $data=$request->validate(['resource'=>'required|in:expense,vendor_ledger,subcontractor_ledger,labour_payment','record_id'=>'required|integer|min:1','attachment'=>'required|file|mimes:pdf,jpg,jpeg,png,webp|max:5120']);
        $data['project_id']=$this->site();
        app(OperationsMutation::class)->run($request,'accounts.attachment',$data,function(OperationsFiles $files) use($request,$data) {
            [$table,$key,$project]=match($data['resource']) { 'expense'=>['site_expenses','id','project_id'],'vendor_ledger'=>['vendor_ledger','vledger_id','vledger_project'],
                'subcontractor_ledger'=>['subcontractor_ledger','sledger_id','sledger_project'],'labour_payment'=>['labour_payments','id','project_id'] };
            DB::table($table)->where($key,$data['record_id'])->where($project,$data['project_id'])->firstOrFail();
            $files->attach($request,$data['resource'],(int)$data['record_id'],$data['project_id']); return $data['record_id'];
        });
        return redirect()->route('user.accountant_close')->with('success','Supporting evidence attached to the selected accounting record.');
    }
}
