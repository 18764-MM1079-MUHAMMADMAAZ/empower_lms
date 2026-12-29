<?php

namespace App\Modules\Integrations\Moodle\Services;

use App\Support\PdfDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use RuntimeException;

/** Makes one PDF, a slide per page, of a slide show that was packed for Moodle as pictures. */
class SlidePdf
{
    private const string SLIDE = '/slides?[-_ ]?0*(\d+)\.(jpe?g|png)\z/i';

    /**
     * @param  Collection<int, object>  $files  of the package
     * @return Collection<int, object> the slides in their order
     */
    public function slides(Collection $files): Collection
    {
        return $files->filter(fn (object $file): bool => preg_match(self::SLIDE, $file->filename) === 1)
            ->sortBy(fn (object $file): int => (int) preg_replace('/\D/', '', $file->filename))->values();
    }

    /** @param  Collection<int, object>  $slides */
    public function make(MoodleSource $source, Collection $slides, string $title): UploadedFile
    {
        $pictures = $slides->map(function (object $slide) use ($source): array {
            $path = $source->path($slide);
            $size = getimagesize($path) ?: throw new RuntimeException("The slide {$slide->filename} is not a picture.");

            return ['data' => "data:{$size['mime']};base64,".base64_encode(file_get_contents($path)), 'ratio' => $size[1] / $size[0]];
        });
        // In points. All slides of a show have the same shape.
        $page = [720.0, round(720 * $pictures->first()['ratio'], 2)];
        $path = tempnam(sys_get_temp_dir(), 'slides');
        file_put_contents($path, PdfDocument::make('moodle.slides', ['title' => $title, 'page' => $page, 'pictures' => $pictures], paper: [0, 0, ...$page]));

        return new UploadedFile($path, $title.'.pdf', test: true);
    }
}
