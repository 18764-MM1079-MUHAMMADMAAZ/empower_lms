<?php

namespace App\Modules\Courses\Data;

use Illuminate\Validation\ValidationException;

/** How long people have for a course, how long it counts, and whether they take it again. Null means no limit, or no repeat. */
final readonly class CourseDates
{
    public const int MAX_DUE_DAYS = 730;

    public const int MAX_MONTHS = 120;

    public const int MAX_RENEW_DAYS = 180;

    /** @throws ValidationException */
    public function __construct(public ?int $dueDays = null, public ?int $validMonths = null, public ?int $renewDays = null)
    {
        $problems = array_filter([
            'dueDays' => $dueDays !== null && ($dueDays < 1 || $dueDays > self::MAX_DUE_DAYS) ? 'Enter 1 to '.self::MAX_DUE_DAYS.' days, or leave it empty.' : null,
            'validMonths' => $validMonths !== null && ($validMonths < 1 || $validMonths > self::MAX_MONTHS) ? 'Enter 1 to '.self::MAX_MONTHS.' months, or leave it empty.' : null,
            'renewDays' => match (true) {
                $renewDays === null => null,
                $renewDays < 1 || $renewDays > self::MAX_RENEW_DAYS => 'Enter 1 to '.self::MAX_RENEW_DAYS.' days.',
                $validMonths === null => 'First enter how many months the course is valid.',
                // Otherwise people would be enrolled again as soon as they finish.
                $renewDays >= $validMonths * 28 => 'This must be shorter than the time the course is valid.',
                default => null,
            },
        ]);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /** @return array{due_days: int|null, valid_months: int|null, renew_days: int|null} */
    public function toArray(): array
    {
        return ['due_days' => $this->dueDays, 'valid_months' => $this->validMonths, 'renew_days' => $this->renewDays];
    }
}
