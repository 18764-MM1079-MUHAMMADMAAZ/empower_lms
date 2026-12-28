<?php

namespace App\Modules\Courses\Enums;

enum CourseStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Published => 'success',
            self::Archived => 'neutral',
        };
    }

    /** A course never goes back to draft: people may already have learned from it. */
    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Draft, self::Archived => $next === self::Published,
            self::Published => $next === self::Archived,
        };
    }
}
