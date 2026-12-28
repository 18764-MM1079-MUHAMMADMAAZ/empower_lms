<?php

namespace App\Modules\Reports\Services;

use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/** Every text is stored as text, so "=1+1" in a name stays a name, and a zero is not taken for nothing. */
class ReportSheet extends DefaultValueBinder implements FromGenerator, WithCustomValueBinder, WithHeadings, WithStrictNullComparison
{
    /**
     * @param  list<string>  $titles
     * @param  Generator<int, list<string|int|null>>  $rows
     */
    public function __construct(private readonly array $titles, private readonly Generator $rows) {}

    /** @return list<string> */
    public function headings(): array
    {
        return $this->titles;
    }

    public function generator(): Generator
    {
        return $this->rows;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        $cell->setValueExplicit($value, is_int($value) ? DataType::TYPE_NUMERIC : ($value === null ? DataType::TYPE_NULL : DataType::TYPE_STRING));

        return true;
    }
}
