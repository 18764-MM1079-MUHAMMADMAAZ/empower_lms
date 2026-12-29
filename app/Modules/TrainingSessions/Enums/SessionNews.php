<?php

namespace App\Modules\TrainingSessions\Enums;

/** Why SessionNotice is sent. */
enum SessionNews: string
{
    case Booked = 'booked';
    case Changed = 'changed';
    case Cancelled = 'cancelled';
    case Tomorrow = 'tomorrow';

    public function title(): string
    {
        return match ($this) {
            self::Booked => 'You have a place in a session',
            self::Changed => 'A session has changed',
            self::Cancelled => 'A session is cancelled',
            self::Tomorrow => 'Your session is tomorrow',
        };
    }
}
