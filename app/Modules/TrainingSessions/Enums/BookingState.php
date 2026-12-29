<?php

namespace App\Modules\TrainingSessions\Enums;

enum BookingState: string
{
    case Booked = 'booked';
    case Attended = 'attended';
    case Missed = 'missed';

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Has a place',
            self::Attended => 'Attended',
            self::Missed => 'Did not come',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Booked => 'info',
            self::Attended => 'success',
            self::Missed => 'danger',
        };
    }
}
