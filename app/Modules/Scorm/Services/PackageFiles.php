<?php

namespace App\Modules\Scorm\Services;

use App\Models\User;
use App\Modules\Courses\Enums\LessonType;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/** Unpacks an upload and finds its files again. Nothing from a package is ever run on the server. */
class PackageFiles
{
    /** What a browser can use. Everything else in a package is left out. */
    private const array TYPES = [
        'html' => 'text/html', 'htm' => 'text/html', 'xhtml' => 'application/xhtml+xml', 'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css',
        'json' => 'application/json', 'xml' => 'text/xml', 'xsd' => 'text/xml', 'dtd' => 'application/xml-dtd', 'txt' => 'text/plain', 'vtt' => 'text/vtt', 'srt' => 'text/plain',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon', 'cur' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg', 'pdf' => 'application/pdf',
    ];

    private const string PROGRAMS = '/(?:\.(?:php\d?|phtml|phar|asp|aspx|ashx|jsp|jspx|cgi|pl|py|rb|sh|exe|dll|com|bat|cmd|msi|scr|ps1|vbs|wsf|hta|jar)|(?:\A|\/)\.(?:htaccess|user\.ini))\z/i';

    private const int MAX_FILES = 10000;

    /** How much larger the content may be than the upload may be. */
    private const int MAX_GROWTH = 3;

    public function __construct(private readonly ManifestReader $manifests, private readonly ContentHost $host) {}

    /**
     * @return array<string, mixed> the columns of a ScormPackage; delete() its folder if it is not saved
     *
     * @throws ValidationException
     */
    public function store(UploadedFile $file, User $by): array
    {
        $limit = LessonType::Scorm->maxMegabytes() * 1024 * 1024;
        $zip = new ZipArchive;
        $source = $file->getRealPath();

        match (true) {
            ! $this->host->isSetUp() => $this->refuse('SCORM packages are not set up on this server yet.'),
            $file->getSize() > $limit => $this->refuse('The file is too large. The limit is '.LessonType::Scorm->maxMegabytes().' MB.'),
            $source === false || $zip->open($source, ZipArchive::RDONLY) !== true => $this->refuse('This is not a zip file.'),
            default => null,
        };

        $folder = 'scorm/'.now()->format('Y/m').'/'.Str::random(40);

        try {
            [$entries, $manifest] = $this->entries($zip);
            $about = $this->manifests->read((string) $zip->getFromIndex($manifest, 5 * 1024 * 1024));

            if (! isset($entries[$about->launchPath]) || ! in_array($this->ending($about->launchPath), ['html', 'htm', 'xhtml'], true)) {
                $this->refuse('The first page of this package is missing.');
            }

            $this->unpack($zip, $entries, $folder, self::MAX_GROWTH * $limit);
        } catch (Throwable $e) {
            $this->delete($folder);

            throw $e;
        } finally {
            $zip->close();
        }

        return [
            'folder' => $folder, 'version' => $about->version, 'launch_path' => $about->launchPath, 'launch_query' => $about->launchQuery, 'launch_data' => $about->launchData, 'passing_score' => $about->passingScore,
            'original_name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'package', 200, '').'.zip',
            'size' => $file->getSize(), 'checksum' => hash_file('sha256', $source), 'uploaded_by' => $by->id,
        ];
    }

    public function delete(string $folder): void
    {
        rescue(fn () => $this->disk()->deleteDirectory($folder));
    }

    /**
     * @param  string  $path  as the browser asked for it
     * @return array{string, string}|null the real file and its type
     */
    public function find(string $folder, string $path): ?array
    {
        $type = self::TYPES[$this->ending($path)] ?? null;

        if ($type === null || ! $this->isPlain($path) || ! $this->disk()->fileExists("{$folder}/{$path}")) {
            return null;
        }

        $file = $this->disk()->path("{$folder}/{$path}");

        // Older packages are not in UTF-8, which is what a browser would be told otherwise.
        if (str_starts_with($type, 'text/')) {
            $type .= mb_check_encoding((string) file_get_contents($file), 'UTF-8') ? '; charset=UTF-8' : '; charset=windows-1252';
        }

        return [$file, $type];
    }

    /**
     * @return array{array<string, int>, int} places in the zip file by path in the package, and the place of the manifest
     *
     * @throws ValidationException
     */
    private function entries(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_FILES) {
            $this->refuse('This package has too many files.');
        }

        $entries = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));

            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/')) {
                continue;
            }

            if (! $this->isPlain($name)) {
                $this->refuse('This package has files with names that are not allowed.');
            }

            if (preg_match(self::PROGRAMS, $name) === 1) {
                $this->refuse('This package contains programs: '.Str::limit(basename($name), 60).'. Ask its maker for one without them.');
            }

            $entries[$name] = $i;
        }

        $manifest = array_find(array_keys($entries), fn (string|int $name): bool => preg_match('#\A(?:[^/]+/)?imsmanifest\.xml\z#i', (string) $name) === 1 && ! isset($entries['imsmanifest.xml']))
            ?? 'imsmanifest.xml';

        if (! isset($entries[$manifest])) {
            $this->refuse('This is not a SCORM package: the file imsmanifest.xml is missing.');
        }

        // Someone zipped the folder instead of what is in it.
        $prefix = str_contains($manifest, '/') ? dirname($manifest).'/' : '';
        $files = [];

        foreach ($entries as $name => $place) {
            if (str_starts_with((string) $name, $prefix) && isset(self::TYPES[$this->ending((string) $name)])) {
                $files[substr((string) $name, strlen($prefix))] = $place;
            }
        }

        return [$files, $entries[$manifest]];
    }

    /**
     * @param  array<string, int>  $entries
     *
     * @throws ValidationException
     */
    private function unpack(ZipArchive $zip, array $entries, string $folder, int $left): void
    {
        foreach ($entries as $name => $place) {
            // The size in the zip file can be a lie, so what really comes out is counted.
            [$from, $to] = [$zip->getStreamIndex($place), fopen('php://temp/maxmemory:'. 8 * 1024 * 1024, 'w+b')];
            $size = $from === false ? false : stream_copy_to_stream($from, $to, $left + 1);
            $left -= (int) $size;

            if ($size === false || $left < 0) {
                $this->refuse($size === false ? 'This zip file is damaged, or it has a password.' : 'The content of this package is too large.');
            }

            rewind($to);
            $this->disk()->writeStream("{$folder}/{$name}", $to);
            is_resource($to) && fclose($to);
            fclose($from);
        }
    }

    /** Stays inside its folder, on every system. */
    private function isPlain(string $path): bool
    {
        return $path !== '' && strlen($path) <= 400 && mb_check_encoding($path, 'UTF-8') && preg_match('/[\x00-\x1F\x7F:*?"<>|\\\\]/', $path) === 0
            && array_all(explode('/', $path), fn (string $part): bool => trim($part, ' .') !== '');
    }

    private function ending(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    private function disk(): Filesystem
    {
        return Storage::disk('lessons');
    }

    /** @throws ValidationException */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
