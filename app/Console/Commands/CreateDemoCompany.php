<?php

namespace App\Console\Commands;

use App\Services\Demo\CompanyShowcase;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateDemoCompany extends Command
{
    protected $signature = 'company:create-demo {code=STPDEMO} {--as-of= : YYYY-MM-DD for the latest sample activity}';
    protected $description = 'Create a NEW isolated fictional company with three sites and extensive showcase records';

    public function handle(CompanyShowcase $showcase): int
    {
        $value = $this->option('as-of') ?: now('Asia/Kolkata')->toDateString();
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) || !CarbonImmutable::hasFormat($value, 'Y-m-d')) {
            $this->error('Use --as-of=YYYY-MM-DD. No records were changed.'); return self::FAILURE;
        }
        try { $result = $showcase->create($this->argument('code'), CarbonImmutable::parse($value,'Asia/Kolkata')); }
        catch (ValidationException $e) { $this->error(collect($e->errors())->flatten()->first()); return self::FAILURE; }
        $this->info('Created '.$result['company_name'].' · company code: '.$result['company_code']);
        $this->line('Login: https://sitetrack.pro/');
        $this->warn('Fictional sample records only. The following NEW random passwords are shown once; store them privately.');
        $this->table(['Role','Username','Password'],array_map(fn($a)=>array_values($a),$result['accounts']));
        $this->table(['Record type','Count'],array_map(fn($type,$count)=>[$type,$count],array_keys($result['counts']),$result['counts']));
        return self::SUCCESS;
    }
}
