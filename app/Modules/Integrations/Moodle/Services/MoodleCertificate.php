<?php

namespace App\Modules\Integrations\Moodle\Services;

use App\Modules\Certificates\Data\CertificateLayout;
use App\Modules\Integrations\Moodle\Data\ImportReport;
use Illuminate\Http\UploadedFile;

/** Reads the designs of Moodle's custom certificates. */
class MoodleCertificate
{
    /** Moodle's element for each field that both know. */
    private const array FIELDS = ['studentname' => '{name}', 'coursename' => '{course}', 'code' => '{number}'];

    public function __construct(private readonly MoodleSource $moodle) {}

    /** @return array{name: string, layout: CertificateLayout, background: ?UploadedFile}|null null when nothing in it can be taken over */
    public function design(int $templateId, ImportReport $report): ?array
    {
        $name = trim(preg_replace('/\s*certificate\s*\z/i', '', (string) $this->moodle->table('customcert_templates')->where('id', $templateId)->value('name'))) ?: "Moodle design {$templateId}";
        $pages = $this->moodle->table('customcert_pages')->where('templateid', $templateId)->orderBy('sequence')->get();

        if ($pages->isEmpty()) {
            return null;
        }

        if ($pages->count() > 1) {
            $report->note("Certificate design \"{$name}\" has several pages. Only the first was taken over.");
        }

        $page = $pages->first();
        [$elements, $background] = [[], null];

        foreach ($this->moodle->table('customcert_elements')->where('pageid', $page->id)->orderBy('sequence')->get() as $row) {
            if ($row->element === 'bgimage') {
                $background = $this->picture((string) $row->data) ?? $background;

                continue;
            }

            $text = match (true) {
                // The LMS issues on the day of finishing, so both kinds of dates are the same.
                $row->element === 'date' => '{finished}',
                $row->element === 'text' => MoodleSource::text($row->data),
                default => self::FIELDS[$row->element] ?? null,
            };

            if ($text === null || $text === '') {
                $report->note("Certificate design \"{$name}\": the element \"{$row->element}\" was left out.");

                continue;
            }

            $elements[] = $this->element($row, $text, (float) $page->width);
        }

        return $elements === [] ? null : [
            'name' => mb_substr($name, 0, 100),
            'layout' => CertificateLayout::from([
                'paper' => abs(max($page->width, $page->height) - 297) <= 2 ? 'a4' : 'letter',
                'orientation' => $page->width >= $page->height ? 'landscape' : 'portrait',
                'elements' => $elements,
            ]),
            'background' => $background,
        ];
    }

    /** @return array<string, mixed> */
    private function element(object $row, string $text, float $pageWidth): array
    {
        $x = (float) $row->posx;
        // The position is that of the left edge, the middle or the right edge of the text.
        [$left, $width, $align] = match ((int) $row->refpoint) {
            1 => [$x - min($x, $pageWidth - $x), 2 * min($x, $pageWidth - $x), 'center'],
            2 => [0, $x, 'right'],
            default => [$x, (float) $row->width ?: $pageWidth - $x, ['C' => 'center', 'R' => 'right'][$row->alignment] ?? 'left'],
        };
        $font = strtolower((string) $row->font);
        $family = preg_replace('/(bi|b|i)\z/', '', $font);

        return [
            'text' => $text, 'x' => $left, 'y' => (float) $row->posy, 'width' => max(5, $width), 'size' => (float) $row->fontsize ?: 12,
            'font' => match (true) {
                str_starts_with($family, 'times') => 'times',
                str_contains($family, 'serif') && ! str_contains($family, 'sans') => 'serif',
                default => 'sans',
            },
            'bold' => str_ends_with($font, 'b') || str_ends_with($font, 'bi'),
            'italic' => preg_match('/(times|helvetica|courier|serif|sans)b?i\z/', $font) === 1,
            'color' => preg_match('/\A#[0-9a-f]{6}\z/i', (string) $row->colour) === 1 ? $row->colour : '#000000',
            'align' => $align,
        ];
    }

    private function picture(string $data): ?UploadedFile
    {
        $where = json_decode($data, true);

        if (! is_array($where) || ($where['filename'] ?? '') === '') {
            return null;
        }

        $file = $this->moodle->table('files')->where('contextid', (int) $where['contextid'])->where('filearea', $where['filearea'])
            ->where('filename', $where['filename'])->where('filesize', '>', 0)->first(['contenthash', 'filename']);

        return $file === null ? null : $this->moodle->upload($file);
    }
}
