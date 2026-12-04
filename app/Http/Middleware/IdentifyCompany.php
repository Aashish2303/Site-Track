<?php

namespace App\Http\Middleware;

use App\Tenancy\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class IdentifyCompany
{
    public function handle(Request $request, Closure $next)
    {
        $context = app(CompanyContext::class);
        $context->requestActive = true;
        $context->id = null;
        try {
            if ($context->ready()) {
                // Only the encrypted session's user ID may bootstrap company identity.
                $user = $context->system(fn () => Auth::user());
                if ($user) {
                    $company = DB::table('companies')->where('id', $user->company_id)->first();
                    if (!$company || ($company->status !== 'active' && !$user->is_platform_admin)) {
                        Auth::logout(); $request->session()->invalidate();
                        return redirect()->route('user.login')->with('error', 'Your company workspace is unavailable. Contact SiteTrack support.');
                    }
                    if ($company->status !== 'active' && !$request->is('platform*', 'user/logout')) { return redirect('/platform'); }
                    $context->id = (int)$company->id;
                    $request->attributes->set('company', $company);
                } elseif ($request->filled('company_code') && is_string($request->company_code)) {
                    $company = DB::table('companies')->where('code', strtoupper(trim($request->company_code)))->where('status', 'active')->first();
                    $context->id = $company ? (int)$company->id : null;
                }
            }
            $response=$next($request);
            if ($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse && $context->ready()) {
                $callback=$response->getCallback(); $company=$context->id;
                $response->setCallback(function () use ($callback,$company,$context) {
                    $context->requestActive=true; $context->id=$company;
                    try { $callback(); } finally { $context->requestActive=false; $context->id=null; }
                });
            }
            return $response;
        } finally { $context->requestActive = false; $context->id = null; }
    }
}
