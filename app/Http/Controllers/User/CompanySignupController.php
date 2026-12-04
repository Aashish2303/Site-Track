<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Rules\AccountPassword;
use App\Tenancy\CompanyContext;
use App\Tenancy\CompanyOnboarding;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CompanySignupController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app(CompanyContext::class)->ready(), 503);
        if ($request->isMethod('get')) { return view('user.login.signup'); }
        if (is_string($request->input('company_code'))) { $request->merge(['company_code'=>strtoupper(trim($request->company_code))]); }
        $data = $request->validate([
            'company_name'=>'required|string|min:2|max:120', 'company_code'=>'required|string|regex:/\A[A-Z][A-Z0-9]{2,23}\z/|unique:companies,code',
            'name'=>'required|string|max:100','username'=>'required|string|regex:/\A[a-zA-Z0-9_]{3,40}\z/',
            'email'=>'required|email|max:255','phone'=>'nullable|string|max:30',
            'password'=>['required','string','confirmed',new AccountPassword], 'password_confirmation'=>'required|string',
            'company_id'=>'prohibited','is_platform_admin'=>'prohibited','is_company_admin'=>'prohibited','role'=>'prohibited',
            'website'=>'nullable|max:0', // Honeypot plus persistent IP rate limits.
        ]);
        try { $user = app(CompanyOnboarding::class)->create($data); }
        catch (QueryException $e) {
            if ($e->getCode() !== '23000') { throw $e; }
            return back()->withErrors(['company_code'=>'These details are already registered. Choose another code or sign in.'])->withInput($request->except('password','password_confirmation'));
        }
        Auth::login($user); $request->session()->regenerate();
        $request->session()->forget('workspace_project_id');
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        return redirect()->route('user.company')->with('success','Your company workspace is ready. Add your team and first project.');
    }
}
