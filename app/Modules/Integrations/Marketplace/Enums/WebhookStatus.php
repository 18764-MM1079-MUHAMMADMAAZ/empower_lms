<?php

namespace App\Modules\Integrations\Marketplace\Enums;

enum WebhookStatus: string
{
    case Received = 'received';
    case Processed = 'processed';

    /** About a practice or person that the LMS does not have, or of an unknown type. */
    case Ignored = 'ignored';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Waiting',
            self::Processed => 'Done',
            self::Ignored => 'Not needed',
            self::Failed => 'Failed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Received => 'warning',
            self::Processed => 'success',
            self::Ignored => 'neutral',
            self::Failed => 'danger',
        };
    }
}
