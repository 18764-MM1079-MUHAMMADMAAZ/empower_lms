<?php

namespace App\Modules\Companies\Enums;

/** Follows the open suspensions. Change it only through the suspend and restore actions. */
enum MembershipStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
