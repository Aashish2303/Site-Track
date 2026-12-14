<?php
namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\ProjectContext;
use Illuminate\Support\Facades\DB;

abstract class OperationsPage extends Controller
{
    protected function site(): int { return app(ProjectContext::class)->id(); }
    protected function history(string $resource,int $id): array
    {
        return ['events'=>DB::table('ops_events as e')->leftJoin('users as u','u.user_id','=','e.actor_id')->where('e.resource',$resource)
            ->where('e.resource_id',$id)->select('e.*','u.user_name')->orderBy('e.id')->get(),
            'files'=>DB::table('ops_files')->where('resource',$resource)->where('resource_id',$id)->orderBy('id')->get()];
    }
}
