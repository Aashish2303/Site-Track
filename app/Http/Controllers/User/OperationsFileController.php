<?php
namespace App\Http\Controllers\User;

use App\Services\OperationsAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OperationsFileController extends OperationsPage
{
    public function show(int $id)
    {
        abort_unless(app(\App\Services\OperationsSchema::class)->ready(),503);
        $f=DB::table('ops_files')->where('id',$id)->firstOrFail();
        if($f->resource==='transfer') {
            OperationsAccess::require('material_transfers'); $site=$this->site();
            DB::table('material_transfers')->where('id',$f->resource_id)->where(fn($q)=>$q->where('from_project_id',$site)->orWhere('to_project_id',$site))->firstOrFail();
        } elseif($f->resource==='delivery_case') {
            abort_unless(app(\App\Services\RoleAccess::class)->allows('user.order_delivery'),403);
            DB::table('delivery_cases')->where('id',$f->resource_id)->firstOrFail();
        } else {
            $permission=match($f->resource) {'change'=>'client_changes','measurement'=>'measurements',default=>'accountant_close'};
            OperationsAccess::require($permission); abort_unless((int)$f->project_id===$this->site(),404);
            // Client confirmation documents may contain commercial estimates.
            if($f->resource==='change') { abort_unless(OperationsAccess::finance(),403); }
        }
        abort_unless(Storage::disk('evidence')->exists($f->path),404);
        return Storage::disk('evidence')->download($f->path,$f->name,['Content-Type'=>$f->mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
