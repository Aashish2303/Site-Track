<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Settings;

class Common
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $settings = Settings::where('settings_status',1)->first();
        if (!$settings) {
            $settings = new Settings(['settings_title'=>'SiteTrack Pro', 'settings_company'=>'SiteTrack Pro', 'settings_favicon'=>'', 'settings_logo'=>'', 'settings_wlogo'=>'']);
        }

        $request->route()->setParameter('settings', $settings);

        return $next($request);
    }
}
