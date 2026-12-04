<?php

namespace App\Http\Middleware;

use App\Services\Demo\TemporaryShowcaseBootstrap;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BootstrapShowcase
{
    public static function eligible(Request $request, string $environment, bool $console): bool
    {
        return TemporaryShowcaseBootstrap::ENABLED && !$console && $environment === 'production'
            && $request->isMethod('GET') && $request->path() === '/'
            && in_array(strtolower($request->getHost()), ['sitetrack.pro', 'www.sitetrack.pro'], true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response->isSuccessful() && self::eligible($request, app()->environment(), app()->runningInConsole())) {
            // One coarse installation indicator; no account details or record data are exposed.
            $response->headers->set('X-SiteTrack-Demo-Setup', app(TemporaryShowcaseBootstrap::class)->state());
        }
        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($response->isSuccessful() && self::eligible($request, app()->environment(), app()->runningInConsole())) {
            // Laravel sends the response before terminable middleware runs. No extra public route exists.
            app(TemporaryShowcaseBootstrap::class)->install();
        }
    }
}
