<?php

namespace App\Modules\Reports\Enums;

use Carbon\CarbonImmutable;

/** How far a trend looks back, and in which steps. The last step is today's and not over yet. */
enum Period: string
{
    case Days = '30-days';
    case Weeks = '13-weeks';
    case Months = '12-months';

    public function label(): string
    {
        return match ($this) {
            self::Days => '30 days',
            self::Weeks => '13 weeks',
            self::Months => '12 months',
        };
    }

    /** @return non-empty-list<CarbonImmutable> the first day of each step */
    public function steps(CarbonImmutable $now): array
    {
        $today = $now->startOfDay();

        return match ($this) {
            self::Days => array_map(fn (int $back): CarbonImmutable => $today->subDays($back), range(29, 0)),
            self::Weeks => array_map(fn (int $back): CarbonImmutable => $today->subDays(7 * $back + 6), range(12, 0)),
            self::Months => array_map(fn (int $back): CarbonImmutable => $today->startOfMonth()->subMonths($back), range(11, 0)),
        };
    }

    /** The same moment one period earlier, so that both are equally far on when they are compared. */
    public function before(CarbonImmutable $moment): CarbonImmutable
    {
        return match ($this) {
            self::Days => $moment->subDays(30),
            self::Weeks => $moment->subDays(91),
            self::Months => $moment->subYearNoOverflow(),
        };
    }

    /** @return array{short: string, long: string} for the axis and for the readout */
    public function describe(CarbonImmutable $step, CarbonImmutable $now): array
    {
        $last = $step->addDays(6)->min($now);

        return match ($this) {
            self::Days => ['short' => $step->format('M j'), 'long' => $step->format('M j, Y')],
            self::Weeks => ['short' => $step->format('M j'), 'long' => $step->format('M j').' – '.$last->format('M j, Y')],
            self::Months => ['short' => $step->format('M'), 'long' => $step->format('F Y').($step->isSameMonth($now) ? ', so far' : '')],
        };
    }
}
