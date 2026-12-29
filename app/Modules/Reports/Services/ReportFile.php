<?php

namespace App\Modules\Reports\Services;

use App\Modules\Reports\Enums\ExportFormat;
use App\Modules\Reports\Models\ReportExport;
use App\Support\PdfDocument;
use Generator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as Format;
use Maatwebsite\Excel\Facades\Excel;

/** Writes the rows of a report. Text from people is never read as a formula by a spreadsheet. */
class ReportFile
{
    /**
     * @param  list<array{string, string}>  $columns  title and type, as in ReportBuilder::columns()
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return string the path on the exports disk
     */
    public function write(ReportExport $export, array $columns, Generator $rows): string
    {
        $titles = array_column($columns, 0);
        $path = Str::random(40).'.'.$export->format->value;

        match ($export->format) {
            ExportFormat::Csv => $this->csv($path, $titles, $rows),
            ExportFormat::Excel => Excel::store(new ReportSheet($titles, $rows), $path, ReportExport::DISK, Format::XLSX),
            ExportFormat::Pdf => Storage::disk(ReportExport::DISK)->put($path, PdfDocument::make('reports.pdf', [
                'title' => $export->kind->label(), 'practice' => $export->company->name ?? 'All practices', 'titles' => $titles, 'widths' => $this->widths($columns), 'rows' => iterator_to_array($rows, false),
            ], 'landscape')),
        };

        return $path;
    }

    /**
     * @param  list<string>  $titles
     * @param  Generator<int, list<string|int|null>>  $rows
     */
    private function csv(string $path, array $titles, Generator $rows): void
    {
        $file = tmpfile();
        // With this mark Excel reads the letters of every language.
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, $titles, escape: '');

        foreach ($rows as $row) {
            fputcsv($file, array_map($this->harmless(...), $row), escape: '');
        }

        rewind($file);
        Storage::disk(ReportExport::DISK)->put($path, $file);
        is_resource($file) && fclose($file);
    }

    /**
     * Text needs more room than numbers and dates.
     *
     * @param  list<array{string, string}>  $columns
     * @return list<float> in percent
     */
    private function widths(array $columns): array
    {
        $shares = array_map(fn (array $column): float => $column[0] === 'Email' ? 2.6 : match ($column[1]) {
            'text' => 1.8, 'state' => 1.3, default => 1.0
        }, $columns);

        return array_map(fn (float $share): float => round(100 * $share / array_sum($shares), 2), $shares);
    }

    private function harmless(string|int|null $value): string|int|null
    {
        if (! is_string($value)) {
            return $value;
        }

        // In many countries Excel starts a new cell at a semicolon.
        $value = preg_replace('/([;\t\r\n][\s"]*)(?=[=+\-@])/', "$1'", $value);

        return preg_match('/\A\s*[=+\-@\t\r]/u', $value) === 1 ? "'".$value : $value;
    }
}
