<?php

namespace App\Modules\Roles\Enums;

/** Who decided a training role. */
enum TrainingRoleSource: string
{
    case Partner = 'partner';
    case User = 'user';
    case Manager = 'manager';
    case Platform = 'platform';
}
