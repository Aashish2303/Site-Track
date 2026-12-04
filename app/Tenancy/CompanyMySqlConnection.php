<?php

namespace App\Tenancy;

class CompanyMySqlConnection extends \Illuminate\Database\MySqlConnection
{
    public function query()
    {
        return new CompanyQueryBuilder($this, $this->getQueryGrammar(), $this->getPostProcessor());
    }
}
