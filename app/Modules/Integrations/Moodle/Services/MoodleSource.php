<?php

namespace App\Modules\Integrations\Moodle\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Reads the database and the files of Moodle with IOMAD. It never writes there. */
class MoodleSource
{
    public function table(string $name): Builder
    {
        return $this->connection()->table($name);
    }

    /** One moment for the whole import, although people may still be learning in Moodle. */
    public function open(): void
    {
        $connection = $this->connection();
        $connection->reconnect();

        if ($connection->getDriverName() === 'mysql') {
            $connection->unprepared('start transaction with consistent snapshot, read only');
        }

        if (! $connection->getSchemaBuilder()->hasTable('local_iomad_track')) {
            throw new RuntimeException('This is not the database of a Moodle with IOMAD.');
        }
    }

    /** @param  string  $sql  one of ours; "{x}" is the table x with Moodle's prefix */
    public function number(string $sql): int
    {
        return (int) $this->connection()->scalar(preg_replace_callback('/\{(\w+)\}/', fn (array $match): string => $this->connection()->getTablePrefix().$match[1], $sql));
    }

    public function close(): void
    {
        $this->connection()->disconnect();
    }

    /** Moodle writes 0 for "never". */
    public static function time(int|string|null $seconds): ?CarbonImmutable
    {
        return (int) $seconds > 0 ? CarbonImmutable::createFromTimestamp((int) $seconds, config('app.timezone')) : null;
    }

    /** Names, questions and answers can contain HTML there. Here they are plain text. */
    public static function text(?string $html): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div|\/li)\b[^>]*>/i', "\n", (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace(['/[^\S\n]+/u', '/\s*\n\s*/u'], [' ', "\n"], $text));
    }

    /** @return Collection<int, object{contenthash: string, filepath: string, filename: string, mimetype: ?string}> files of a course module, the main one first */
    public function moduleFiles(int $moduleId, string $component): Collection
    {
        return $this->table('files as f')->join('context as c', 'c.id', '=', 'f.contextid')->where('c.contextlevel', 70)->where('c.instanceid', $moduleId)
            ->where('f.component', $component)->where('f.filearea', 'content')->where('f.filesize', '>', 0)
            ->orderByDesc('f.sortorder')->orderBy('f.id')->get(['f.contenthash', 'f.filepath', 'f.filename', 'f.mimetype']);
    }

    /** The file as if it had been uploaded, so that it passes the same checks. */
    public function upload(object $file): UploadedFile
    {
        return new UploadedFile($this->path($file), $file->filename, test: true);
    }

    /** Moodle names each file after its checksum, which shows whether the copy is complete. */
    public function path(object $file): string
    {
        $hash = $file->contenthash;
        $path = rtrim((string) config('moodle.data_path'), '/\\')."/filedir/{$hash[0]}{$hash[1]}/{$hash[2]}{$hash[3]}/{$hash}";

        if (! is_file($path) || sha1_file($path) !== $hash) {
            throw new RuntimeException("The file \"{$file->filename}\" is missing or damaged in Moodle's data folder ({$path}).");
        }

        return $path;
    }

    private function connection(): Connection
    {
        return DB::connection('moodle');
    }
}
