<?php

namespace App\Modules\Enrollments\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel;
use Throwable;
use ZipArchive;

/** Turns a spreadsheet of staff into rows. What the browser says about the file proves nothing, so its content decides. */
class StaffFileReader
{
    public const MAX_PEOPLE = 500;

    public const MAX_KILOBYTES = 2048;

    /** Far beyond the allowed number of people, so that empty rows between them do not hide anyone. */
    private const LAST_ROW = 5000;

    private const MAX_UNPACKED_BYTES = 50 * 1024 * 1024;

    /** Accepted headings, without spaces and signs. */
    private const HEADINGS = [
        'name' => ['name', 'fullname'],
        'email' => ['email', 'emailaddress'],
        'role' => ['trainingrole', 'role'],
    ];

    public function __construct(private readonly Excel $excel) {}

    /**
     * @return list<array{line: int, name: string, email: string, role: string}>
     *
     * @throws ValidationException
     */
    public function read(UploadedFile $file): array
    {
        if ($file->getSize() > self::MAX_KILOBYTES * 1024) {
            $this->refuse('The file is too large. The limit is '.(self::MAX_KILOBYTES / 1024).' MB.');
        }

        $content = (string) $file->get();
        $type = str_starts_with($content, "PK\x03\x04") ? $this->checkWorkbook((string) $file->getRealPath()) : $this->checkText($content);
        $sheet = new StaffFileRows(self::LAST_ROW, mb_check_encoding($content, 'UTF-8') ? 'UTF-8' : 'CP1252');

        try {
            $this->excel->import($sheet, $file, null, $type);
        } catch (Throwable $e) {
            // The library's message can quote the file, so only the kind of error is kept.
            logger()->notice('A staff file could not be read.', ['error' => $e::class]);
            $this->refuse('The file could not be read. Save it again as an Excel workbook (.xlsx) or CSV file.');
        }

        return $this->people(array_map(fn (array $row): array => array_map($this->text(...), $row), $sheet->rows ?? []));
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<array{line: int, name: string, email: string, role: string}>
     *
     * @throws ValidationException
     */
    private function people(array $rows): array
    {
        $rows = array_filter($rows, fn (array $row): bool => implode('', $row) !== '');

        if ($rows === []) {
            $this->refuse('The file is empty.');
        }

        $headingRow = array_key_first($rows);
        $columns = $this->columns($rows[$headingRow]);
        unset($rows[$headingRow]);
        $people = [];

        foreach ($rows as $index => $row) {
            $people[] = ['line' => $index + 1] + array_map(fn (int $column): string => $row[$column] ?? '', $columns);
        }

        if ($people === []) {
            $this->refuse('The file has headings but no people.');
        }

        if (count($people) > self::MAX_PEOPLE) {
            $this->refuse('The file has more than '.self::MAX_PEOPLE.' people. Split a longer list into several files.');
        }

        return $people;
    }

    /**
     * @param  list<string>  $headings
     * @return array{name: int, email: int, role: int}
     *
     * @throws ValidationException
     */
    private function columns(array $headings): array
    {
        $headings = array_map(fn (string $heading): string => preg_replace('/[^a-z]/', '', Str::lower($heading)), $headings);
        $columns = [];

        foreach (self::HEADINGS as $field => $accepted) {
            $found = array_keys(array_intersect($headings, $accepted));

            if (count($found) !== 1) {
                $this->refuse('The first row must have the headings Name, Email and Training role, each once.');
            }

            $columns[$field] = $found[0];
        }

        return $columns;
    }

    /** @throws ValidationException */
    private function checkWorkbook(string $path): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->refuseType();
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
                $this->refuseType();
            }

            $unpacked = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $unpacked += $entry['size'] ?? 0;

                if (stripos($entry['name'] ?? '', 'vbaProject') !== false) {
                    $this->refuse('This file contains macros. Save it as an Excel workbook (.xlsx) or CSV file.');
                }
            }

            if ($unpacked > self::MAX_UNPACKED_BYTES) {
                $this->refuse('The file holds too much data. Copy only the list of people into a new workbook.');
            }
        } finally {
            $zip->close();
        }

        return Excel::XLSX;
    }

    /** @throws ValidationException */
    private function checkText(string $content): string
    {
        // No text file has these: it is an old .xls workbook, an image, a program or another encoding.
        if (preg_match('/[\x00-\x08\x0E-\x1F]/', $content) === 1 || str_starts_with($content, '%PDF')) {
            $this->refuseType();
        }

        return Excel::CSV;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? Str::squish((string) $value) : '';
    }

    /** @throws ValidationException */
    private function refuseType(): never
    {
        $this->refuse('This is not an Excel workbook (.xlsx) or CSV file.');
    }

    /** @throws ValidationException */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
