<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\Schema;

/** Request-owned context. Never derive company access from a submitted record ID. */
class CompanyContext
{
    public bool $requestActive = false;
    public ?int $id = null;
    private int $systemDepth = 0;
    private ?bool $installed = null;

    public function ready(): bool
    {
        return $this->installed ??= Schema::hasTable('company_installations');
    }

    public function constrained(): bool
    {
        return $this->requestActive && $this->systemDepth === 0 && $this->ready();
    }

    public function system(callable $callback): mixed
    {
        $this->systemDepth++;
        try { return $callback(); } finally { $this->systemDepth--; }
    }

    public function forCompany(int $id, callable $callback): mixed
    {
        $previous = [$this->requestActive, $this->id];
        $this->requestActive = true;
        $this->id = $id;
        try { return $callback(); } finally { [$this->requestActive, $this->id] = $previous; }
    }
}
