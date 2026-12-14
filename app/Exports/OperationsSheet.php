<?php
namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class OperationsSheet extends DefaultValueBinder implements FromArray,WithHeadings,WithTitle,ShouldAutoSize,WithCustomValueBinder
{
    public function __construct(private string $name,private array $data) {}
    public function array(): array { return $this->data['rows']; }
    public function headings(): array { return $this->data['headings']; }
    public function title(): string { return $this->name; }
    public function bindValue(Cell $cell,$value): bool
    {
        if (is_string($value)) { $cell->setValueExplicit($value,DataType::TYPE_STRING); return true; }
        return parent::bindValue($cell,$value);
    }
}
