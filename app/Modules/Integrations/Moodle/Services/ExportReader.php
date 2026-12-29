<?php

namespace App\Modules\Integrations\Moodle\Services;

use App\Modules\Integrations\Moodle\Data\ExportFormat;
use App\Modules\Integrations\Moodle\Models\MoodleExportFile;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Reads an export file. Nothing in it is trusted: only the known tables, columns and file names are
 * taken, and it never holds SQL. The tables go into a small database of their own, which then stands
 * in for Moodle's, so that a file and a live connection are imported by the same code.
 */
class ExportReader
{
    private const int MAX_ENTRIES = 50_000;

    private const int MAX_BYTES = 20 * 1024 ** 3;

    private const int MAX_ROW = 16 * 1024 ** 2;

    /** Without these, larger exports take very long. */
    private const array INDEXES = [
        'context' => ['instanceid'], 'files' => ['contextid'], 'course_modules' => ['course'], 'course_modules_completion' => ['userid', 'coursemoduleid'],
        'company_users' => ['userid'], 'question_attempts' => ['questionusageid'], 'question_attempt_steps' => ['questionattemptid'],
        'question_attempt_step_data' => ['attemptstepid'], 'question_answers' => ['question'], 'question_versions' => ['questionbankentryid'],
        'question_references' => ['itemid'], 'quiz_attempts' => ['userid'], 'user_enrolments' => ['userid'],
    ];

    /** @var array{folder: string, connection: array<string, mixed>, data_path: ?string}|null */
    private ?array $opened = null;

    /** Kept here and not passed on: an exception would hold it, and with it the file, open. */
    private ?PDO $tables = null;

    /**
     * Whether it is a complete export, without unpacking it.
     *
     * @return array{created_at: string, site: string, facts: array<string, int>, rows: array<string, int>, files: int}
     */
    public function manifest(string $path): array
    {
        $zip = $this->zip($path);

        try {
            return $this->check($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * From here on MoodleSource reads the file, until close().
     *
     * @param  Closure(string): void  $step
     */
    public function open(string $path, Closure $step): void
    {
        $this->sweep();
        $zip = $this->zip($path);
        $folder = $this->workFolder().'/'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($folder, 0700);
        $this->opened = ['folder' => $folder, 'connection' => config('database.connections.moodle'), 'data_path' => config('moodle.data_path')];

        try {
            $manifest = $this->check($zip);
            $step('Reading the tables of the export file');
            $this->tables = new PDO('sqlite:'.$folder.'/moodle.sqlite', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $this->tables($zip, $manifest['rows']);
            $step('Unpacking videos, documents and pictures');
            $this->files($zip, $folder);
        } finally {
            $this->tables = null;
            $zip->close();
        }

        config(['moodle.data_path' => $folder, 'database.connections.moodle' => ['driver' => 'sqlite', 'database' => $folder.'/moodle.sqlite', 'prefix' => '']]);
        DB::purge('moodle');
    }

    public function close(): void
    {
        if ($this->opened !== null) {
            DB::purge('moodle');
            config(['moodle.data_path' => $this->opened['data_path'], 'database.connections.moodle' => $this->opened['connection']]);
            File::deleteDirectory($this->opened['folder']);
            $this->opened = null;
        }
    }

    /** What a process that died has left behind. No import takes a day. */
    public function sweep(): void
    {
        foreach (glob($this->workFolder().'/*', GLOB_ONLYDIR) ?: [] as $folder) {
            if (filemtime($folder) < now()->subDay()->getTimestamp()) {
                File::deleteDirectory($folder);
            }
        }
    }

    private function workFolder(): string
    {
        return Storage::disk(MoodleExportFile::DISK)->path('moodle-work');
    }

    private function zip(string $path): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('This is not a ZIP file, or it is damaged. Upload the file that the export tool made.');
        }

        return $zip;
    }

    /** @return array{created_at: string, site: string, facts: array<string, int>, rows: array<string, int>, files: int} */
    private function check(ZipArchive $zip): array
    {
        $stat = $zip->statName('manifest.json');
        $manifest = $stat !== false && $stat['size'] < 100_000 ? json_decode((string) $zip->getFromName('manifest.json'), true) : null;

        if (! is_array($manifest) || ($manifest['format'] ?? null) !== ExportFormat::NAME) {
            throw new RuntimeException('This file was not made by the export tool of this page.');
        }

        if (($manifest['version'] ?? null) !== ExportFormat::VERSION) {
            throw new RuntimeException('This file was made by another version of the export tool. Download the tool again and make a new export.');
        }

        [$bytes, $files] = [0, 0];

        for ($i = 0; $i < min($zip->numFiles, self::MAX_ENTRIES + 1); $i++) {
            $entry = $zip->statIndex($i);
            $bytes += $entry['size'];
            $isFile = preg_match('#\Afiledir/([0-9a-f]{2})/([0-9a-f]{2})/\1\2[0-9a-f]{36}\z#', $entry['name']) === 1;
            $files += (int) $isFile;

            if (! $isFile && $entry['name'] !== 'manifest.json' && ! (preg_match('#\Atables/(\w+)\.jsonl\z#', $entry['name'], $match) === 1 && isset(ExportFormat::TABLES[$match[1]]))) {
                throw new RuntimeException('This file holds something that does not belong in an export. Make a new one.');
            }
        }

        if ($zip->numFiles > self::MAX_ENTRIES || $bytes > self::MAX_BYTES) {
            throw new RuntimeException('This file is too large to be an export.');
        }

        $isNumber = fn (mixed $number): bool => is_int($number) && $number >= 0;
        $rows = array_filter((array) ($manifest['rows'] ?? []), $isNumber);

        if (array_diff_key(ExportFormat::TABLES, $rows) !== [] || $files !== ($manifest['files'] ?? null)) {
            throw new RuntimeException('This export is not complete. Make a new one.');
        }

        return [
            'created_at' => mb_substr((string) ($manifest['created_at'] ?? ''), 0, 20),
            'site' => mb_substr((string) ($manifest['site'] ?? ''), 0, 200),
            'facts' => array_intersect_key(array_filter((array) ($manifest['facts'] ?? []), $isNumber), ExportFormat::FACTS),
            'rows' => array_intersect_key($rows, ExportFormat::TABLES),
            'files' => $files,
        ];
    }

    /** @param  array<string, int>  $expected */
    private function tables(ZipArchive $zip, array $expected): void
    {
        $this->tables->exec('pragma journal_mode = off');
        $this->tables->exec('pragma synchronous = off');

        foreach (ExportFormat::TABLES as $table => $columns) {
            $names = array_map(fn (string $column): string => rtrim($column, '*'), $columns);
            $this->tables->exec("create table \"{$table}\" (id integer primary key, ".implode(', ', array_map(fn (string $column): string => '"'.rtrim($column, '*').'" '.(str_ends_with($column, '*') ? 'text' : 'numeric'), $columns)).')');

            foreach (self::INDEXES[$table] ?? [] as $column) {
                $this->tables->exec("create index \"{$table}_{$column}\" on \"{$table}\" (\"{$column}\")");
            }

            $this->tables->beginTransaction();
            $rows = $this->rows($zip, $table, ['id', ...$names]);
            $this->tables->commit();

            if ($rows !== $expected[$table]) {
                throw new RuntimeException("The export is not complete: the table {$table} has {$rows} rows instead of {$expected[$table]}. Make a new one.");
            }
        }
    }

    /** @param  list<string>  $names */
    private function rows(ZipArchive $zip, string $table, array $names): int
    {
        $stream = $zip->getStream("tables/{$table}.jsonl") ?: throw new RuntimeException("The export is not complete: the table {$table} is missing.");
        $insert = $this->tables->prepare("insert into \"{$table}\" values (?".str_repeat(', ?', count($names) - 1).')');
        $rows = 0;

        while (($line = fgets($stream, self::MAX_ROW)) !== false) {
            $row = json_decode($line, true);

            if (! is_array($row) || array_keys($row) !== $names || array_filter($row, fn (mixed $value): bool => $value !== null && ! is_scalar($value)) !== []) {
                throw new RuntimeException("The table {$table} in the export is damaged. Make a new one.");
            }

            $insert->execute(array_values($row));
            $rows++;
        }

        fclose($stream);

        return $rows;
    }

    /** The import itself checks each file against its checksum. */
    private function files(ZipArchive $zip, string $folder): void
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            if (str_starts_with($name, 'filedir/')) {
                File::ensureDirectoryExists(dirname("{$folder}/{$name}"), 0700);
                $in = $zip->getStream($name) ?: throw new RuntimeException('A file in the export is damaged. Make a new one.');
                $out = fopen("{$folder}/{$name}", 'wb');

                if (stream_copy_to_stream($in, $out) !== $zip->statIndex($i)['size']) {
                    throw new RuntimeException('The files of the export could not be unpacked. Is the disk of the LMS full?');
                }

                fclose($in);
                fclose($out);
            }
        }
    }
}
