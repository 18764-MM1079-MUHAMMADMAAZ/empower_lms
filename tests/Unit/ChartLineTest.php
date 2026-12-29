<?php

namespace Tests\Unit;

use App\Support\ChartLine;
use PHPUnit\Framework\TestCase;

class ChartLineTest extends TestCase
{
    public function test_the_axis_ends_at_a_round_number_above_the_highest_value(): void
    {
        $this->assertSame([4, 4, 8, 20, 40, 80, 2000, 8000], array_map(ChartLine::top(...), [0, 4, 5, 20, 21, 80, 1384, 7413]));
    }

    public function test_values_become_points_of_a_line(): void
    {
        $points = ChartLine::points([0, 5, 10], 10);

        $this->assertSame('M0 100 L50 50 L100 0', ChartLine::path($points));
        $this->assertSame([['x' => 0.0, 'y' => 100.0]], ChartLine::points([0], 0));
    }
}
