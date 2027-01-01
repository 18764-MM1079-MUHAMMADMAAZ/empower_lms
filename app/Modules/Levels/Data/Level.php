<?php

namespace App\Modules\Levels\Data;

/** The level that someone has with their points. Each one needs 50 points more than the one before. */
final readonly class Level
{
    public const int HIGHEST = 30;

    private const int STEP = 50;

    public int $number;

    public function __construct(public int $points)
    {
        $number = 1;

        while ($number < self::HIGHEST && $points >= self::startsAt($number + 1)) {
            $number++;
        }

        $this->number = $number;
    }

    /** The points that a level begins with. */
    public static function startsAt(int $number): int
    {
        return intdiv(self::STEP * $number * ($number - 1), 2);
    }

    /** Null on the highest level. */
    public function pointsToNext(): ?int
    {
        return $this->number === self::HIGHEST ? null : self::startsAt($this->number + 1) - $this->points;
    }

    /** How far on the way from this level to the next. */
    public function percent(): int
    {
        if ($this->number === self::HIGHEST) {
            return 100;
        }

        $start = self::startsAt($this->number);

        return intdiv(100 * ($this->points - $start), self::startsAt($this->number + 1) - $start);
    }
}
