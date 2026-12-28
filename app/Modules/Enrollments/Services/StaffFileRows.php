<?php

namespace App\Modules\Enrollments\Services;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithLimit;
use Maatwebsite\Excel\Concerns\WithReadFilter;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/** Reads the first sheet as plain values. Formulas are never calculated, and cells outside the limits are never loaded. */
class StaffFileRows implements IReadFilter, ToArray, WithColumnLimit, WithCustomCsvSettings, WithLimit, WithReadFilter
{
    private const LAST_COLUMN = 'Z';

    /** @var list<list<mixed>>|null */
    public ?array $rows = null;

    public function __construct(private readonly int $lastRow, private readonly string $encoding) {}

    /** @param  array<array-key, mixed>  $array */
    public function array(array $array): void
    {
        $this->rows ??= $array;
    }

    public function readFilter(): IReadFilter
    {
        return $this;
    }

    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        return $row <= $this->lastRow && Coordinate::columnIndexFromString($columnAddress) <= Coordinate::columnIndexFromString(self::LAST_COLUMN);
    }

    public function limit(): int
    {
        return $this->lastRow;
    }

    public function endColumn(): string
    {
        return self::LAST_COLUMN;
    }

    /** @return array<string, mixed> */
    public function getCsvSettings(): array
    {
        // No delimiter: the reader finds out whether it is a comma, semicolon or tab.
        return ['delimiter' => null, 'input_encoding' => $this->encoding];
    }
}
