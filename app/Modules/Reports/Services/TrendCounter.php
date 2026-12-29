<?php

namespace App\Modules\Reports\Services;

use App\Modules\Reports\Data\Trend;
use App\Modules\Reports\Enums\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Counts records by the steps of a period, in local days. */
class TrendCounter
{
    /** @param  Builder<covariant Model>  $records */
    public function count(string $name, Builder $records, string $column, Period $period, CarbonImmutable $now): Trend
    {
        $steps = $period->steps($now);
        $before = $records->clone()->where($column, '>=', $period->before($steps[0])->utc())->where($column, '<', $period->before($now)->utc())->count();
        $records->where($column, '>=', $steps[0]->utc())->where($column, '<=', $now->utc());

        // The database knows only UTC, so it is told where each step begins and ends.
        foreach ($steps as $index => $step) {
            $end = $steps[$index + 1] ?? $now->addSecond();
            $records->selectRaw("sum({$column} >= ? and {$column} < ?) as step_{$index}", [$step->utc(), $end->utc()]);
        }

        return new Trend($name, array_map(intval(...), array_values((array) $records->toBase()->first())), $before);
    }
}
