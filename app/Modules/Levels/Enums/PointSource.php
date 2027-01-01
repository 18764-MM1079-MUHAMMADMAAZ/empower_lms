<?php

namespace App\Modules\Levels\Enums;

/** What gives points. PointTotals counts it. */
enum PointSource: string
{
    case Lesson = 'lesson';
    case Policy = 'policy';
    case Quiz = 'quiz';
    case Course = 'course';

    public function points(): int
    {
        return match ($this) {
            self::Lesson => 10,
            self::Policy => 15,
            self::Quiz => 25,
            self::Course => 100,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Lesson => 'Finish a lesson',
            self::Policy => 'Confirm a policy',
            self::Quiz => 'Pass a quiz',
            self::Course => 'Finish a course',
        };
    }
}
