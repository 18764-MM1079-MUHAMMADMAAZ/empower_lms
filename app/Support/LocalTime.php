<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Moments are stored in UTC. A day, however, begins and ends at midnight where the practices are, in the
 * zone of config('app.local_timezone'). To show a moment use $moment->local(). Columns that hold only a
 * day, such as the first day of a course, are never converted.
 */
class LocalTime
{
    public static function zone(): string
    {
        return config('app.local_timezone');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    /** @return string such as 2026-12-29 */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** @param  string  $day  such as 2026-12-29 */
    public static function startOf(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, self::zone())->startOfDay()->utc();
    }

    /**
     * The first moment that is no longer part of the day. Two days a year do not have 24 hours.
     *
     * @param  string  $day  such as 2026-12-29
     */
    public static function endOf(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, self::zone())->startOfDay()->addDay()->utc();
    }
}
