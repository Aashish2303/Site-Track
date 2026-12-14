<?php
namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class OperationsWorkbook implements WithMultipleSheets
{
    public function __construct(private array $tables) {}
    public function sheets(): array
    {
        $sheets=[]; foreach($this->tables as $title=>$data) { $sheets[]=new OperationsSheet($title,$data); } return $sheets;
    }
}
