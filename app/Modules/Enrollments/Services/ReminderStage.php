<?php

namespace App\Modules\Enrollments\Services;

use Carbon\CarbonImmutable;

/**
 * Which reminder belongs to a day: 1 a week before the due date, 2 on the day before, and 3 to 6 on the
 * day after and once a week after that. Each is sent once. If a day was missed, the newest one is sent.
 */
class ReminderStage
{
    public const int DAYS_BEFORE = 7;

    public const int LAST = 6;

    private const int FIRST_LATE = 3;

    /** @param  string  $enrolledOn  days, such as 2026-12-29 */
    public static function of(string $dueOn, string $enrolledOn, string $today): int
    {
        [$due, $enrolled, $now] = array_map(CarbonImmutable::parse(...), [$dueOn, $enrolledOn, $today]);
        $daysLeft = (int) $now->diffInDays($due);

        return match (true) {
            $daysLeft < 0 => min(self::LAST, self::FIRST_LATE + intdiv(-$daysLeft - 1, 7)),
            // They were told about the course and its date only just now.
            $enrolled->diffInDays($now) < 2, $daysLeft > self::DAYS_BEFORE => 0,
            $daysLeft > 1 => 1,
            default => 2,
        };
    }
}
