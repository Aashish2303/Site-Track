<?php

namespace App\Tenancy;

/** In-process integration tests use the same company query boundary as production MySQL. */
class CompanySqliteConnection extends \Illuminate\Database\SQLiteConnection
{
    public function query()
    {
        return new CompanyQueryBuilder($this, $this->getQueryGrammar(), $this->getPostProcessor());
    }
}
