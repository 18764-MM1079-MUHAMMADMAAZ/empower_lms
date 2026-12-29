<?php

namespace App\Modules\Reports\Enums;

/** How far one person is with one course, as shown in the completion reports. */
enum TrainingState: string
{
    case Finished = 'finished';
    case InProgress = 'progress';
    case NotStarted = 'new';
    /** Finished, but too long ago to count. */
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Finished => 'Finished',
            self::InProgress => 'In progress',
            self::NotStarted => 'Not started',
            self::Expired => 'No longer valid',
        };
    }
}
