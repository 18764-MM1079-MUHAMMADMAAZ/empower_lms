<?php

namespace App\Modules\Reports\Data;

use Illuminate\Support\Facades\Validator;

/** What someone chose. It only narrows a report: whose records they may see is decided elsewhere. */
final readonly class ReportFilters
{
    private function __construct(
        public ?int $departmentId,
        public ?int $courseId,
        public string $person,
        public string $practice,
        public ?string $from,
        public ?string $until,
    ) {}

    /** @param  array<string, mixed>  $data  straight from the browser; what makes no sense is left out */
    public static function of(array $data): self
    {
        $text = fn (string $key): string => is_scalar($data[$key] ?? null) ? mb_substr(trim((string) $data[$key]), 0, 100) : '';
        $id = fn (string $key): ?int => ctype_digit($text($key)) && strlen($text($key)) < 19 ? (int) $text($key) : null;
        $date = fn (string $key): ?string => Validator::make([$key => $text($key)], [$key => ['required', 'date_format:Y-m-d']])->passes() ? $text($key) : null;

        return new self($id('departmentId'), $id('courseId'), $text('person'), $text('practice'), $date('from'), $date('until'));
    }

    /** @return array<string, int|string> only what was chosen */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
