<?php
namespace App\Services;

use App\Tenancy\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Server-side idempotency and a single company lock for coupled operations. */
class OperationsMutation
{
    public function run(Request $request, string $action, array $data, callable $work): int
    {
        $request->validate(['submission_key'=>'required|uuid','attachment'=>'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120']);
        $hash=hash('sha256',json_encode([$action,$data,$request->file('attachment') ? hash_file('sha256',$request->file('attachment')->getRealPath()) : null]));
        $files=new OperationsFiles;
        try {
            return DB::transaction(function () use ($request,$action,$hash,$work,$files) {
                DB::table('companies')->where('id',app(CompanyContext::class)->id)->lockForUpdate()->firstOrFail();
                $prior=DB::table('ops_mutations')->where('submission_key',$request->submission_key)->first();
                if ($prior) {
                    abort_unless($prior->action===$action && $prior->request_hash===$hash && (int)$prior->actor_id===(int)$request->user()->user_id,409,
                        'This submission was already used with different details. Reload the page.');
                    return (int)$prior->resource_id;
                }
                $id=(int)$work($files);
                DB::table('ops_mutations')->insert(['submission_key'=>$request->submission_key,'action'=>$action,'request_hash'=>$hash,
                    'actor_id'=>$request->user()->user_id,'resource_id'=>$id,'created_at'=>now()]);
                return $id;
            });
        } catch (\Throwable $e) { $files->cleanup(); throw $e; }
    }

    public static function event(string $resource, int $id, ?int $project, string $action, mixed $before, mixed $after, ?string $reason=null): void
    {
        DB::table('ops_events')->insert(['resource'=>$resource,'resource_id'=>$id,'project_id'=>$project,'action'=>$action,
            'before_data'=>$before===null ? null : json_encode($before),'after_data'=>json_encode($after),'reason'=>$reason,
            'actor_id'=>auth()->id(),'created_at'=>now()]);
    }
}
