<?php

namespace App\Modules\Integrations\Moodle\Enums;

enum ImportSource: string
{
    case Connection = 'connection';
    case File = 'file';

    public function label(): string
    {
        return match ($this) {
            self::Connection => 'Live connection',
            self::File => 'Export file',
        };
    }
}
