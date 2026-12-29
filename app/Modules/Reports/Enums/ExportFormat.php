<?php

namespace App\Modules\Reports\Enums;

enum ExportFormat: string
{
    case Excel = 'xlsx';
    case Csv = 'csv';
    case Pdf = 'pdf';

    public function label(): string
    {
        return match ($this) {
            self::Excel => 'Excel',
            self::Csv => 'CSV',
            self::Pdf => 'PDF',
        };
    }

    /** What a queue worker can make in its three minutes and with 256 MB, as measured. */
    public function maxRows(): int
    {
        return match ($this) {
            self::Excel => 10_000,
            self::Csv => 100_000,
            self::Pdf => 500,
        };
    }

    /** Up to this many rows a file takes a second or two, as measured, so nobody has to wait for a queue worker. */
    public function rowsAtOnce(): int
    {
        return match ($this) {
            self::Excel => 1_000,
            self::Csv => 5_000,
            self::Pdf => 100,
        };
    }

    public function mime(): string
    {
        return match ($this) {
            self::Excel => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Csv => 'text/csv; charset=UTF-8',
            self::Pdf => 'application/pdf',
        };
    }
}
