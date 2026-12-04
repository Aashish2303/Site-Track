<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CompanyPlatformAdmin extends Command
{
    protected $signature='company:platform-admin {company_code} {username} {--revoke}';
    protected $description='Grant or revoke platform administration for one explicitly selected existing account';

    public function handle(): int
    {
        if (!app(\App\Tenancy\CompanyContext::class)->ready()) { $this->error('Install company workspaces first.');return self::FAILURE; }
        $company=DB::table('companies')->where('code',strtoupper($this->argument('company_code')))->first();
        $user=$company ? DB::table('users')->where('company_id',$company->id)->where('user_lname',$this->argument('username'))->where('user_status',1)->first() : null;
        if (!$user) { $this->error('An active account matching the company code and username was not found.');return self::FAILURE; }
        $grant=!$this->option('revoke');
        if (!$grant && $user->is_platform_admin && DB::table('users')->where('is_platform_admin',true)->where('user_status',1)->count()<=1) {
            $this->error('Keep at least one active platform administrator.');return self::FAILURE;
        }
        DB::transaction(function () use ($user,$grant) {
            DB::table('users')->where('user_id',$user->user_id)->update(['is_platform_admin'=>$grant]);
            DB::table('company_events')->insert(['company_id'=>$user->company_id,'actor_id'=>null,
                'action'=>$grant?'PLATFORM_ADMIN_GRANTED':'PLATFORM_ADMIN_REVOKED','details'=>json_encode(['user_id'=>$user->user_id,'source'=>'console'])]);
        });
        $this->info('Platform access updated. The account keeps its existing password.');return self::SUCCESS;
    }
}
