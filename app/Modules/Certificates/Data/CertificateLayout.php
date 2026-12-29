<?php

namespace App\Modules\Certificates\Data;

use App\Modules\Certificates\Models\Certificate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Paper and texts of a certificate. Positions and widths are in millimetres from the top left
 * corner of the page, letter sizes in points.
 *
 * @phpstan-type Element array{text: string, x: float, y: float, width: float, size: float, font: string, bold: bool, italic: bool, color: string, align: string}
 */
final readonly class CertificateLayout
{
    /** Long and short side. */
    public const array PAPERS = ['letter' => [279.4, 215.9], 'a4' => [297.0, 210.0]];

    public const array FONTS = ['sans' => 'Sans', 'serif' => 'Serif', 'times' => 'Times'];

    /** What can stand in a text and is filled in for each certificate. */
    public const array FIELDS = [
        '{name}' => 'Name of the learner',
        '{course}' => 'Course',
        '{practice}' => 'Practice',
        '{finished}' => 'Date finished',
        '{issued}' => 'Date issued',
        '{valid_until}' => 'Valid until, with its date (empty without an end)',
        '{number}' => 'Certificate number',
        '{check_address}' => 'Address to check it',
    ];

    public const int MAX_ELEMENTS = 40;

    /** @param  list<Element>  $elements */
    private function __construct(public string $paper, public string $orientation, public array $elements) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public static function from(array $input): self
    {
        $data = Validator::make($input, [
            'paper' => ['required', 'string', Rule::in(array_keys(self::PAPERS))],
            'orientation' => ['required', 'string', Rule::in(['landscape', 'portrait'])],
            'elements' => ['required', 'array', 'list', 'max:'.self::MAX_ELEMENTS],
            'elements.*' => ['array'],
            'elements.*.text' => ['required', 'string', 'max:500'],
            'elements.*.x' => ['required', 'numeric', 'between:0,297'],
            'elements.*.y' => ['required', 'numeric', 'between:0,297'],
            'elements.*.width' => ['required', 'numeric', 'between:5,297'],
            'elements.*.size' => ['required', 'numeric', 'between:5,100'],
            'elements.*.font' => ['required', 'string', Rule::in(array_keys(self::FONTS))],
            'elements.*.bold' => ['required', 'boolean'],
            'elements.*.italic' => ['required', 'boolean'],
            'elements.*.color' => ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'elements.*.align' => ['required', 'string', Rule::in(['left', 'center', 'right'])],
        ], ['elements.required' => 'Add at least one text.'], [
            'elements' => 'texts',
            'elements.*.text' => 'text :position',
            'elements.*.x' => 'left position of text :position',
            'elements.*.y' => 'top position of text :position',
            'elements.*.width' => 'width of text :position',
            'elements.*.size' => 'letter size of text :position',
            'elements.*.color' => 'color of text :position',
        ])->validate();

        return new self($data['paper'], $data['orientation'], array_map(fn (array $element): array => [
            'text' => $element['text'],
            'x' => round((float) $element['x'], 1),
            'y' => round((float) $element['y'], 1),
            'width' => round((float) $element['width'], 1),
            'size' => round((float) $element['size'], 1),
            'font' => $element['font'],
            'bold' => (bool) $element['bold'],
            'italic' => (bool) $element['italic'],
            'color' => strtolower($element['color']),
            'align' => $element['align'],
        ], $data['elements']));
    }

    /** What a new design begins with. */
    public static function starter(): self
    {
        $line = fn (string $text, float $y, float $size, array $more = []): array => [...['text' => $text, 'x' => 25, 'y' => $y, 'width' => 229.4, 'size' => $size, 'font' => 'sans', 'bold' => false, 'italic' => false, 'color' => '#173a59', 'align' => 'center'], ...$more];

        return self::from(['paper' => 'letter', 'orientation' => 'landscape', 'elements' => [
            $line('Certificate of Completion', 40, 30, ['bold' => true, 'color' => '#0e3a61']),
            $line('This certifies that', 65, 12),
            $line('{name}', 76, 24, ['bold' => true]),
            $line('has completed the course', 98, 12),
            $line('{course}', 108, 18, ['bold' => true, 'color' => '#0e3a61']),
            $line('for {practice} on {finished}', 128, 12),
            $line("Certificate number\n{number}", 185, 9, ['width' => 80, 'align' => 'left']),
            $line("Check this certificate at\n{check_address}", 185, 9, ['x' => 134.4, 'width' => 120, 'align' => 'right']),
        ]]);
    }

    /** @return array{0: float, 1: float} width and height in millimetres */
    public function pageSize(): array
    {
        return $this->orientation === 'landscape' ? self::PAPERS[$this->paper] : array_reverse(self::PAPERS[$this->paper]);
    }

    /** @return array{paper: string, orientation: string, elements: list<Element>} */
    public function toArray(): array
    {
        return ['paper' => $this->paper, 'orientation' => $this->orientation, 'elements' => $this->elements];
    }

    /** @return array<string, string> what stands for each field on this certificate */
    public static function values(Certificate $certificate): array
    {
        return [
            '{name}' => Str::limit($certificate->learner_name, 70),
            '{course}' => Str::limit($certificate->course_title, 130),
            '{practice}' => Str::limit($certificate->company_name, 90),
            '{finished}' => $certificate->completed_at->local()->format('F j, Y'),
            '{issued}' => $certificate->issued_at->local()->format('F j, Y'),
            '{valid_until}' => $certificate->expires_on === null ? '' : 'Valid until '.$certificate->expires_on->format('F j, Y'),
            '{number}' => $certificate->number,
            '{check_address}' => route('certificate.verify', $certificate->number),
        ];
    }
}
