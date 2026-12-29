<?php

namespace App\Modules\Companies\Enums;

use Illuminate\Support\Str;

/** The three parts of the LMS. One person can use more than one. */
enum Portal: string
{
    case Learner = 'learner';
    case Practice = 'practice';
    case Platform = 'platform';

    public static function ofRoute(?string $route): self
    {
        return match (true) {
            Str::startsWith((string) $route, 'platform.') => self::Platform,
            Str::startsWith((string) $route, 'company.') => self::Practice,
            default => self::Learner,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Learner => 'My learning',
            self::Practice => 'Practice',
            self::Platform => 'Platform',
        };
    }

    /** The page where the portal begins. */
    public function home(): string
    {
        return match ($this) {
            self::Learner => 'dashboard',
            self::Practice => 'company.overview',
            self::Platform => 'platform.overview',
        };
    }
}
