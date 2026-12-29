<?php

/*
 * Empower LMS: export of a Moodle with IOMAD.
 *
 * Run it on the Moodle server, as a user who may read Moodle's config.php and data folder:
 *
 *     php empower-moodle-export.php /path/to/moodle/config.php /path/to/export.zip
 *
 * It only reads. Moodle stays online and nothing in it is changed. The file has names, email addresses
 * and training records of people, but no passwords. Keep it private, and delete it after the import.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$tables = json_decode('__TABLES__', true);
$only = json_decode('__ONLY__', true);
$facts = json_decode('__FACTS__', true);

function stop_export(string $why): never
{
    fwrite(STDERR, $why.PHP_EOL);
    exit(1);
}

if ($argc < 2 || ! is_file($argv[1])) {
    stop_export('Usage: php '.basename(__FILE__).' /path/to/moodle/config.php [/path/to/export.zip]');
}

foreach (['mysqli', 'zip', 'json'] as $extension) {
    if (! extension_loaded($extension)) {
        stop_export("PHP on this server needs the extension \"{$extension}\".");
    }
}

// Moodle then only reads its settings and does not start: no cache, session or log is touched.
define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true);
require realpath($argv[1]);

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
set_time_limit(0);

if (! isset($CFG->dbhost, $CFG->dbname, $CFG->dataroot)) {
    stop_export('This is not the config.php of a Moodle.');
}

if (! in_array($CFG->dbtype, ['mysqli', 'mariadb', 'auroramysql'], true)) {
    stop_export("This tool knows MySQL and MariaDB. This Moodle uses {$CFG->dbtype}.");
}

$target = $argv[2] ?? getcwd().DIRECTORY_SEPARATOR.'moodle-export-'.date('Y-m-d-His').'.zip';
$folder = realpath(dirname($target));

if ($folder === false || ! is_writable($folder)) {
    stop_export('The folder for the export does not exist or cannot be written to.');
}

// There, everybody could download it.
$website = str_replace('\\', '/', dirname(realpath($argv[1]))).'/';

if (str_starts_with(str_replace('\\', '/', $folder).'/', $website)) {
    stop_export("Choose a folder outside the website of Moodle ({$website}), or anyone could download the export.");
}

$target = $folder.DIRECTORY_SEPARATOR.basename($target);

if (file_exists($target)) {
    stop_export("{$target} exists already.");
}

umask(0077);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$work = sys_get_temp_dir().DIRECTORY_SEPARATOR.'moodle-export-'.bin2hex(random_bytes(8));
mkdir($work, 0700);
register_shutdown_function(function () use ($work): void {
    array_map('unlink', glob($work.DIRECTORY_SEPARATOR.'*') ?: []);
    @rmdir($work);
});

try {
    $options = (array) ($CFG->dboptions ?? []);
    $database = new mysqli($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, $CFG->dbname, (int) ($options['dbport'] ?? 0) ?: null, ($options['dbsocket'] ?? '') && is_string($options['dbsocket']) ? $options['dbsocket'] : null);
    $database->set_charset('utf8mb4');
    $database->query('set session transaction isolation level repeatable read');
    // One moment for the whole export, although people may be learning.
    $database->query('start transaction with consistent snapshot, read only');

    $withPrefix = fn (string $sql): string => preg_replace_callback('/\{(\w+)\}/', fn (array $match): string => '`'.$CFG->prefix.$match[1].'`', $sql);
    $zip = new ZipArchive;

    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        stop_export("{$target} cannot be written.");
    }

    $rows = $files = [];

    foreach ($tables as $table => $columns) {
        $names = array_map(fn (string $column): string => rtrim($column, '*'), ['id', ...$columns]);
        $list = implode(', ', array_map(fn (string $name): string => "`{$name}`", $names));
        $result = $database->query($withPrefix("select {$list} from {{$table}}".(isset($only[$table]) ? " where {$only[$table]}" : '').' order by id'), MYSQLI_USE_RESULT);
        $file = $work.DIRECTORY_SEPARATOR.$table.'.jsonl';
        $out = fopen($file, 'w');
        $rows[$table] = 0;

        while ($row = $result->fetch_assoc()) {
            fwrite($out, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
            $rows[$table]++;

            if ($table === 'files') {
                $files[$row['contenthash']] = $row['filename'];
            }
        }

        $result->free();
        fclose($out);
        $zip->addFile($file, "tables/{$table}.jsonl");
        echo str_pad($table, 32).$rows[$table].PHP_EOL;
    }

    $numbers = [];

    foreach ($facts as $name => $sql) {
        $numbers[$name] = (int) $database->query($withPrefix($sql))->fetch_row()[0];
    }

    $filedir = rtrim($CFG->filedir ?? $CFG->dataroot.'/filedir', '/\\');
    $bytes = 0;

    foreach ($files as $hash => $name) {
        $place = "{$hash[0]}{$hash[1]}/{$hash[2]}{$hash[3]}/{$hash}";
        $path = $filedir.'/'.$place;

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("The file \"{$name}\" is not in Moodle's data folder, or this user may not read it ({$path}).");
        }

        $zip->addFile($path, 'filedir/'.$place);
        // Videos and pictures do not get smaller.
        $zip->setCompressionName('filedir/'.$place, ZipArchive::CM_STORE);
        $bytes += filesize($path);
    }

    $zip->addFromString('manifest.json', json_encode([
        'format' => '__NAME__',
        'version' => (int) '__VERSION__',
        'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'site' => (string) ($CFG->wwwroot ?? ''),
        'facts' => $numbers,
        'rows' => $rows,
        'files' => count($files),
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

    echo PHP_EOL.count($files).' files, '.round($bytes / 1048576).' MB. Writing the export, please wait...'.PHP_EOL;

    if (! $zip->close()) {
        throw new RuntimeException('The export could not be written. Is the disk full?');
    }

    $database->rollback();
} catch (Throwable $e) {
    if (isset($zip)) {
        @$zip->unchangeAll();
        @$zip->close();
        @unlink($target);
    }

    stop_export('No export was made. '.$e->getMessage());
}

echo PHP_EOL."Done: {$target} (".round(filesize($target) / 1048576).' MB)'.PHP_EOL;
echo 'Upload it in Empower LMS on the page "Data import", then delete it here.'.PHP_EOL;
