<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Tenancy\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CompanyController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()->isCompanyAdmin(), 403);
        $company = DB::table('companies')->where('id', app(CompanyContext::class)->id)->first();
        abort_unless($company,404);
        return view('user.company.index', ['set'=>'company','company'=>$company,'sites'=>DB::table('projects')->where('project_trash', 1)->count()]);
    }

    public function platform(Request $request)
    {
        abort_unless(Auth::user()?->is_platform_admin && (int)Auth::user()->user_status===1, 403);
        if ($request->isMethod('post')) {
            $data = $request->validate(['company'=>'required|integer|exists:companies,id','name'=>'required|string|min:2|max:120',
                'plan'=>'required|in:free,starter,growth,legacy','status'=>'required|in:active,suspended','site_limit'=>'required|integer|min:1|max:10000']);
            $id = app(CompanyContext::class)->id;
            if ((int)$data['company']===$id && $data['status']!=='active') { return back()->withErrors(['status'=>'You cannot suspend your own workspace.']); }
            DB::transaction(function () use ($data) {
                abort_unless(DB::table('companies')->where('id', $data['company'])->lockForUpdate()->first(),404);
                $count = app(CompanyContext::class)->system(fn () => DB::table('projects')->where('company_id', $data['company'])->where('project_trash', 1)->count());
                if ($data['site_limit']<$count) { throw \Illuminate\Validation\ValidationException::withMessages(['site_limit'=>'The site limit cannot be below the existing site count.']); }
                DB::table('companies')->where('id', $data['company'])->update(collect($data)->except('company')->all()+['updated_at'=>now()]);
                app(CompanyContext::class)->system(fn () => DB::table('company_events')->insert(['company_id'=>$data['company'],'actor_id'=>Auth::id(),
                    'action'=>'COMPANY_UPDATED','details'=>json_encode(collect($data)->except('name')->all())]));
            });
            return back()->with('success','Company updated.');
        }
        $companies = DB::table('companies')->orderBy('id')->paginate(25);
        return view('user.company.platform', ['set'=>'platform','companies'=>$companies]);
    }
}
