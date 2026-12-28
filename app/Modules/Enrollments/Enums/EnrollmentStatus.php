<?php

namespace App\Modules\Enrollments\Enums;

enum EnrollmentStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Completed = 'completed';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Enrolled',
            self::Suspended => 'Paused',
            self::Completed => 'Finished',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'info',
            self::Suspended => 'warning',
            self::Completed => 'success',
            self::Withdrawn => 'neutral',
        };
    }

    /** Still to be done. A person has at most one open enrollment per course. */
    public function isOpen(): bool
    {
        return $this === self::Active || $this === self::Suspended;
    }

    /** What a manager may change by hand. Finishing comes only from the learning itself. */
    public function canBecome(self $status): bool
    {
        return match ($status) {
            self::Active => $this === self::Suspended,
            self::Suspended => $this === self::Active,
            self::Withdrawn => $this->isOpen(),
            self::Completed => false,
        };
    }
}
