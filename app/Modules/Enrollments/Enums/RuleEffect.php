<?php

namespace App\Modules\Enrollments\Enums;

enum RuleEffect: string
{
    case Assign = 'assign';
    /** Only in a practice's own rules: keeps a course from being assigned there, whichever rule gives it. */
    case Exclude = 'exclude';

    public function label(): string
    {
        return match ($this) {
            self::Assign => 'Enroll automatically',
            self::Exclude => 'Do not enroll automatically',
        };
    }
}
