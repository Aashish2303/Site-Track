<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OperationsFiles
{
    private array $paths=[];

    public function attach(Request $request, string $resource, int $id, ?int $project): void
    {
        if (!$file=$request->file('attachment')) { return; }
        $mime=$file->getMimeType();
        $image=str_starts_with($mime,'image/');
        $path='companies/'.app(\App\Tenancy\CompanyContext::class)->id.'/operations/'.Str::random(40).($image ? '.jpg' : '.pdf');
        $this->paths[]=$path;
        Storage::disk('evidence')->put($path,$image ? app(PrivateUploads::class)->imageBytes($file->getRealPath()) : file_get_contents($file->getRealPath()));
        DB::table('ops_files')->insert(['resource'=>$resource,'resource_id'=>$id,'project_id'=>$project,'path'=>$path,
            'name'=>$image ? 'site-photo.jpg' : 'supporting-document.pdf','mime'=>$image ? 'image/jpeg' : 'application/pdf',
            'created_by'=>auth()->id(),'created_at'=>now()]);
    }

    public function cleanup(): void { foreach($this->paths as $path) { Storage::disk('evidence')->delete($path); } }
}
