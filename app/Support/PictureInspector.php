<?php

namespace App\Support;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Decides by looking into the file. The name and type that the browser sends prove nothing. */
class PictureInspector
{
    public const int MAX_MEGABYTES = 5;

    /** Paper at 300 dots per inch has 9 million. Many more would only cost memory. */
    private const int MAX_PIXELS = 20_000_000;

    private const array TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    /**
     * @param  string  $field  the form field that shows what is wrong
     * @return array{extension: string, mime: string, width: int, height: int}
     *
     * @throws ValidationException
     */
    public function inspect(UploadedFile $file, string $field): array
    {
        if ($file->getSize() > self::MAX_MEGABYTES * 1024 * 1024) {
            $this->refuse($field, 'The picture is too large. The limit is '.self::MAX_MEGABYTES.' MB.');
        }

        $path = $file->getRealPath();
        $detected = $path === false ? false : (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $size = isset(self::TYPES[$detected]) ? @getimagesize($path) : false;

        if ($size === false || $size['mime'] !== $detected) {
            $this->refuse($field, 'This is not a JPG or PNG picture.');
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            $this->refuse($field, 'The picture has too many pixels. For a full page 3300 by 2550 is enough.');
        }

        return ['extension' => self::TYPES[$detected], 'mime' => $detected, 'width' => $size[0], 'height' => $size[1]];
    }

    /** @throws ValidationException */
    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
