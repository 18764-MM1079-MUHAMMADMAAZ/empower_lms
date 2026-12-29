<?php

namespace App\Modules\Certificates\Services;

use App\Modules\Certificates\Data\CertificateLayout;
use App\Modules\Certificates\Models\Certificate;
use App\Support\PdfDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CertificatePdf
{
    public const string DISK = 'lessons';

    public function make(Certificate $certificate): string
    {
        $version = $certificate->designVersion;

        if ($version === null) {
            return PdfDocument::make('certificates.'.$certificate->design, ['certificate' => $certificate], 'landscape');
        }

        // A certificate without its background would look wrong, so a missing file is an error.
        $picture = $version->background_path === null ? null : (Storage::disk(self::DISK)->get($version->background_path)
            ?? throw new RuntimeException("The background of certificate design version {$version->id} is missing."));

        return $this->draw($certificate, $version->layout(), $picture, $version->background_mime);
    }

    /** Shows a design with made-up names. */
    public function sample(CertificateLayout $layout, ?string $picture, ?string $mime): string
    {
        $certificate = (new Certificate)->forceFill([
            'number' => 'EMP-XXXXX-XXXXX', 'learner_name' => 'Alexandra Johnson', 'course_title' => 'Sample Course',
            'company_name' => 'Sample Practice', 'completed_at' => now(), 'issued_at' => now(), 'expires_on' => now()->addYear(),
        ]);

        return $this->draw($certificate, $layout, $picture, $mime);
    }

    private function draw(Certificate $certificate, CertificateLayout $layout, ?string $picture, ?string $mime): string
    {
        $values = CertificateLayout::values($certificate);
        $elements = array_map(function (array $element) use ($values): array {
            // In one pass, so that a name which looks like a field stays as it is.
            $text = strtr($element['text'], $values);

            return [...$element, 'text' => $text, 'family' => $this->family($element['font'], $text)];
        }, $layout->elements);

        return PdfDocument::make('certificates.custom', [
            'title' => 'Certificate '.$certificate->number,
            'page' => $layout->pageSize(),
            'elements' => $elements,
            'background' => $picture === null ? null : "data:{$mime};base64,".base64_encode($picture),
        ], $layout->orientation, $layout->paper);
    }

    /** Times has only the letters of Western Europe. Other names are set in a similar font that has theirs. */
    private function family(string $font, string $text): string
    {
        return match (true) {
            $font === 'sans' => 'DejaVu Sans',
            $font === 'times' && preg_match('/\A[\x{0009}-\x{007E}\x{00A0}-\x{00FF}\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{2022}\x{2026}]*\z/u', $text) === 1 => 'Times-Roman',
            default => 'DejaVu Serif',
        };
    }
}
