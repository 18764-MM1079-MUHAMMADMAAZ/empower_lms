<?php

namespace App\Modules\Integrations\Moodle\Enums;

enum ImportStatus: string
{
    case Waiting = 'waiting';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return $this === self::Waiting || $this === self::Running;
    }

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Starting',
            self::Running => 'Running',
            self::Completed => 'Done',
            self::Failed => 'Failed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Waiting, self::Running => 'info',
            self::Completed => 'success',
            self::Failed => 'danger',
        };
    }
}
