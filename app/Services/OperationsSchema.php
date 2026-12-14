<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperationsSchema
{
    public function ready(): bool
    {
        return Schema::hasTable('operations_installations') && DB::table('operations_installations')->where('version', 1)->exists();
    }
}
