<?php

namespace App\Modules\Integrations\Marketplace\Enums;

enum ReconciliationStatus: string
{
    case Running = 'running';
    case Completed = 'completed';

    /** Something is left that somebody has to look at. */
    case Unresolved = 'unresolved';

    /** The Marketplace did not give a complete answer. Nobody's access was changed because of it. */
    case Aborted = 'aborted';

    /** Too many would have lost access at once. A platform admin has to decide. */
    case Stopped = 'stopped';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Running',
            self::Completed => 'Done',
            self::Unresolved => 'Done, with open points',
            self::Aborted => 'Broken off',
            self::Stopped => 'Stopped for safety',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Completed => 'success',
            self::Unresolved => 'warning',
            self::Aborted, self::Stopped => 'danger',
        };
    }
}
