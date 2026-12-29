<?php

namespace App\Support;

/** Turns numbers into the points of an SVG line in a box of 100 by 100, with zero at the bottom. */
class ChartLine
{
    /** The top of an axis with four equal steps of round, whole numbers. */
    public static function top(int $highest): int
    {
        for ($power = 1; ; $power *= 10) {
            foreach ([1, 2, 5] as $step) {
                if (4 * $step * $power >= $highest) {
                    return 4 * $step * $power;
                }
            }
        }
    }

    /**
     * @param  list<int>  $values
     * @return list<array{x: float, y: float}>
     */
    public static function points(array $values, int $top): array
    {
        $last = max(1, count($values) - 1);

        return array_map(fn (int $index, int $value): array => ['x' => round(100 * $index / $last, 2), 'y' => round(100 - 100 * $value / max(1, $top), 2)], array_keys($values), $values);
    }

    /** @param  list<array{x: float, y: float}>  $points */
    public static function path(array $points): string
    {
        return 'M'.implode(' L', array_map(fn (array $point): string => $point['x'].' '.$point['y'], $points));
    }
}
