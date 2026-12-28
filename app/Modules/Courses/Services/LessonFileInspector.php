<?php

namespace App\Modules\Courses\Services;

use App\Modules\Courses\Enums\LessonType;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Decides by looking into the file. The name and type that the browser sends prove nothing. */
class LessonFileInspector
{
    /** Main part and stored type of the Office formats that cannot hold macros. */
    private const OFFICE = [
        'docx' => ['word/document.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx' => ['xl/workbook.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'pptx' => ['ppt/presentation.xml', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
    ];

    /**
     * @return array{extension: string, mime: string}
     *
     * @throws ValidationException
     */
    public function inspect(UploadedFile $file, LessonType $type): array
    {
        if ($file->getSize() > $type->maxMegabytes() * 1024 * 1024) {
            $this->refuse("The file is too large. The limit is {$type->maxMegabytes()} MB.");
        }

        $path = $file->getRealPath();
        $detected = $path === false ? false : (new finfo(FILEINFO_MIME_TYPE))->file($path);

        return match (true) {
            $type === LessonType::Video && $detected === 'video/mp4' => ['extension' => 'mp4', 'mime' => 'video/mp4'],
            $type === LessonType::Pdf && $detected === 'application/pdf' => ['extension' => 'pdf', 'mime' => 'application/pdf'],
            $type === LessonType::Document && $path !== false => $this->office($path),
            default => $this->refuse($type === LessonType::Video ? 'This is not an MP4 video.' : 'This is not a PDF file.'),
        };
    }

    /**
     * @return array{extension: string, mime: string}
     *
     * @throws ValidationException
     */
    private function office(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->refuse('This is not a Word, Excel or PowerPoint file (docx, xlsx or pptx).');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (preg_match('/vbaProject|\.(?:exe|dll|js|vbs|bat|cmd|ps1|scr|com|msi)\z/i', (string) $zip->getNameIndex($i)) === 1) {
                    $this->refuse('This file contains macros or programs. Save it without them and try again.');
                }
            }

            foreach (self::OFFICE as $extension => [$mainPart, $mime]) {
                if ($zip->locateName('[Content_Types].xml') !== false && $zip->locateName($mainPart) !== false) {
                    return ['extension' => $extension, 'mime' => $mime];
                }
            }
        } finally {
            $zip->close();
        }

        $this->refuse('This is not a Word, Excel or PowerPoint file (docx, xlsx or pptx).');
    }

    /** @throws ValidationException */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
