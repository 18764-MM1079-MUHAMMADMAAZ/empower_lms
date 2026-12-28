<?php

namespace App\Modules\Identity\Enums;

/** Blocked stops the person everywhere; a membership is suspended per company. */
enum UserStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}
