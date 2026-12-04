<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Mail\ResetAccountPassword;
use App\Models\User;
use App\Rules\AccountPassword;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

class LoginController extends Controller
{
    public function index(Request $request)
    {
        if ($request->isMethod('post')) {
            $data = $request->validate(['company_code'=>'nullable|string|max:24', 'user_lname' => 'required|string|max:255', 'user_password' => 'required|string|max:1024']);
            app(\App\Services\Demo\TemporaryShowcaseBootstrap::class)->installForOwnerLogin($request);
            $context = app(\App\Tenancy\CompanyContext::class);
            if ($context->ready()) {
                // Preserve old Company #1 sign-ins during the rollout; the new form always asks for the code.
                $code = strtoupper(trim($data['company_code'] ?? config('tenancy.legacy_code', 'AASHISH')));
                $company = \DB::table('companies')->where('code', $code)->where('status', 'active')->first();
                $context->id = $company ? (int)$company->id : null;
            }
            $user = User::where('user_lname', $data['user_lname'])->first();
            // Always do a bcrypt check, including unknown accounts, to reduce timing disclosure.
            $hash = $user?->user_password ?? \Illuminate\Support\Facades\Cache::rememberForever('auth.dummy-hash', fn () => Hash::make(\Illuminate\Support\Str::random(64)));
            $valid = Hash::check($data['user_password'], $hash);
            if (! $valid || ! $user || (int) $user->user_status !== 1 || ! $user->role || (int) $user->role->role_status !== 1) {
                return redirect()->route('user.login')->with('error', 'Unable to sign in with those details.')->withInput($request->only('user_lname'));
            }
            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->forget('workspace_project_id');
            $request->session()->put('password_hash_web', $user->getAuthPassword());

            return redirect()->intended(route('user.projects'));
        }

        return view('user.login.login', ['set' => 'login', 'companyReady'=>app(\App\Tenancy\CompanyContext::class)->ready()]);
    }

    public function forgot_password(Request $request)
    {
        $context=app(\App\Tenancy\CompanyContext::class);
        if ($context->ready() && !$request->filled('company_code') && $request->isMethod('post')) {
            $company=\DB::table('companies')->where('code',config('tenancy.legacy_code'))->where('status','active')->first();
            $context->id=$company ? (int)$company->id : null;
        }
        if ($request->isMethod('post')) {
            $data = $request->validate(['user_email' => 'required|string|email|max:255']);
            try {
                Password::sendResetLink(['user_email' => $data['user_email'], 'user_status' => 1], function (User $user, string $token) {
                    \Helper::mailConfig();
                    $company=app(\App\Tenancy\CompanyContext::class)->ready() ? \DB::table('companies')->where('id',$user->company_id)->value('code') : null;
                    $path = route('user.reset_password', [], false).'#'.http_build_query(['token'=>$token,'company_code'=>$company]);
                    Mail::to($user->user_email)->send(new ResetAccountPassword(rtrim(config('app.url'), '/').$path));
                });
            } catch (\Throwable $e) {
                // Do not log reset tokens, SMTP credentials or account identifiers.
                logger()->warning('mail.delivery_failed', ['event' => 'mail.delivery_failed']);
            }

            return redirect()->route('user.login')->with('success', 'If the account is eligible, a password reset link will be sent.');
        }

        return view('user.login.forgot_password');
    }

    public function reset_password(Request $request)
    {
        $context=app(\App\Tenancy\CompanyContext::class);
        if ($context->ready() && !$request->filled('company_code') && $request->isMethod('post')) {
            $company=\DB::table('companies')->where('code',config('tenancy.legacy_code'))->where('status','active')->first();
            $context->id=$company ? (int)$company->id : null;
        }
        if ($request->isMethod('post')) {
            $data = $request->validate([
                'user_email' => 'required|string|email|max:255', 'token' => 'required|string|size:64',
                'password' => ['required', 'string', 'confirmed', new AccountPassword],
                'password_confirmation' => 'required|string',
            ]);
            $status = Password::reset([
                'user_email' => $data['user_email'], 'user_status' => 1, 'token' => $data['token'],
                'password' => $data['password'], 'password_confirmation' => $data['password_confirmation'],
            ], function (User $user, string $password) {
                $user->user_password = Hash::make($password);
                $user->user_vpassword = '';
                $user->user_updated_on = now();
                $user->save();
                event(new PasswordReset($user));
            });
            if ($status === Password::PASSWORD_RESET) {
                return redirect()->route('user.login')->with('success', 'Password updated. Please sign in.');
            }

            return back()->with('error', 'Unable to reset the password. Request a new link.');
        }

        return response()->view('user.login.reset_password', ['token' => '', 'email' => ''])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
