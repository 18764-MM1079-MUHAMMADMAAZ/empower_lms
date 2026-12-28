<?php

namespace App\Modules\Entitlements\Enums;

/** Who one purchase covers. Seats are added once the Marketplace sells them. */
enum AccessScope: string
{
    case PracticeWide = 'practice_wide';
}
