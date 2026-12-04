<?php

namespace App\Services\Demo;

use App\Tenancy\CompanyContext;
use App\Services\WorkflowSchema;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;

/** Temporary, fixed-purpose activation. Remove after the owner's demo has been installed. */
class TemporaryShowcaseBootstrap
{
    public const ENABLED = true;
    public const CODE = 'STPDEMO';
    public const RELEASE = 'meridian-showcase-20261204-v1';
    private const KEY = 'temporary-showcase:'.self::RELEASE;
    private const HASHES = [
        'admin' => '$2y$12$bouayO.kz7c4ZDZsKSv8.O86Emgr0MicV7My59y/4.8xnMlflS8QC',
        'md' => '$2y$12$pHNo0yCHr1qauHvXArQZueuQ0zKSdMPBzA7I3pjDOoVCPMS9wpog2',
        'sales' => '$2y$12$qmtL5I1yq34aYj82O79Q/ujqdLQajFhHbVJa3c.46/aE/7fZNnUIK',
        'qms' => '$2y$12$1MVnulMtouQXq/NINZpplOGeGwOQy/pDBMh6uiePZnamNTbHE2bdW',
        'accounts' => '$2y$12$wKTiYiLNU/x5ccq4DU.WuOjZR4qwSmGhYB/UMiyCQz7/d3wMVICT.',
        'engineer1' => '$2y$12$Oy25qAUVo4Zgv.x8yhgnEuxkZsgrLMgVm2sebnJfleKKdu6JQr5x6',
        'engineer2' => '$2y$12$2CkakP8uM9CG9Jak8VERxe0k8c6JiNYsp6L.WxpDoF6qyMtr3dU8G',
        'engineer3' => '$2y$12$EFOJhE11ld9w3nxPW1M/vuk/W47/3DKrWUnGf9j7rF0p2hV2NcoFe',
        'incharge1' => '$2y$12$STjRqnBdMGRhb9qH3nZjbugGglf6cId0wy3drfxRE1LHnTfYiPb9K',
        'incharge2' => '$2y$12$9PPbX2PgGCSLuzVvPMXjhunFnpwV7ylBrbIoObyV3Yzru.eVdY07m',
        'incharge3' => '$2y$12$zIcvrtxsLecMRnoC9YEueu8PUKrO53hljcPy/dsgvuG/wfMlIUlBG',
    ];

    protected function verifiers(): array { return self::HASHES; }

    /** A fixed, credential-protected fallback on hosts that defer background termination. */
    public function installForOwnerLogin(Request $request): void
    {
        if (!self::ENABLED || !$request->isMethod('POST')
            || !in_array(strtolower($request->getHost()), ['sitetrack.pro', 'www.sitetrack.pro'], true)
            || strtoupper(trim((string)$request->input('company_code'))) !== self::CODE
            || $request->input('user_lname') !== 'admin') { return; }
        $password=$request->input('user_password');
        if (!is_string($password) || !Hash::check($password, $this->verifiers()['admin'])) { return; }
        $this->install(true);
    }

    public function state(): string
    {
        try {
            $cached = Cache::get(self::KEY);
            if (in_array($cached, ['ready', 'existing'], true)) { return $cached; }
            if (!app(CompanyContext::class)->ready() || !app(WorkflowSchema::class)->ready()) { return 'waiting'; }
            $state = app(CompanyContext::class)->system(function () {
                $company = DB::table('companies')->where('code', self::CODE)->first();
                if (!$company) { return 'pending'; }
                $installed = DB::table('company_events')->where('company_id', $company->id)
                    ->where('action', 'DEMO_BOOTSTRAP_CREATED')->where('details->release', self::RELEASE)->exists();
                return $installed ? 'ready' : 'existing';
            });
            if (in_array($state, ['ready', 'existing'], true)) { Cache::forever(self::KEY, $state); }
            return $state;
        } catch (\Throwable $e) { return 'unavailable'; }
    }

    public function install(bool $waitForLock = false): string
    {
        $state = $this->state();
        if (in_array($state, ['ready', 'existing', 'waiting', 'unavailable'], true)) { return $state; }
        $lock = null;
        try {
            if (Cache::get(self::KEY.':retry')) { return 'pending'; }
            $lock = Cache::lock(self::KEY.':lock', 180);
            if ($waitForLock) { $lock->block(30); }
            elseif (!$lock->get()) { return 'preparing'; }
            // Recheck after acquiring the lease: another request may have just finished.
            $state = $this->state();
            if ($state !== 'pending') { return $state; }
            if (function_exists('set_time_limit')) { @set_time_limit(120); }
            DB::transaction(function () {
                $result = app(CompanyShowcase::class)->create(self::CODE, CarbonImmutable::parse('2026-12-04', 'Asia/Kolkata'));
                app(CompanyContext::class)->forCompany($result['company_id'], function () {
                    foreach ($this->verifiers() as $username => $hash) {
                        if ((password_get_info($hash)['algoName'] ?? '') !== 'bcrypt') { throw new \RuntimeException('Invalid demo account verifier.'); }
                        $changed = DB::table('users')->where('user_lname', $username)->update(['user_password' => $hash]);
                        if ($changed !== 1) { throw new \RuntimeException('A demo account was not created.'); }
                    }
                    if (count($this->verifiers()) !== 11) { throw new \RuntimeException('Incomplete demo account verifiers.'); }
                    DB::table('company_events')->insert(['actor_id' => null, 'action' => 'DEMO_BOOTSTRAP_CREATED', 'details' => json_encode(['release' => self::RELEASE])]);
                });
                // Random intermediate credentials are never written to logs, the response or disk.
                unset($result);
            });
            Cache::forever(self::KEY, 'ready');
            return 'ready';
        } catch (\Throwable $e) {
            try { Cache::put(self::KEY.':retry', true, 60); } catch (\Throwable $ignored) {}
            Log::warning('Temporary showcase setup did not complete.', ['release' => self::RELEASE]);
            return 'unavailable';
        } finally {
            if ($lock) { try { $lock->release(); } catch (\Throwable $ignored) {} }
        }
    }
}
