<?php

namespace App\Modules\Reports\Enums;

enum ExportStatus: string
{
    case Waiting = 'waiting';
    case Ready = 'ready';
    case Failed = 'failed';
}
