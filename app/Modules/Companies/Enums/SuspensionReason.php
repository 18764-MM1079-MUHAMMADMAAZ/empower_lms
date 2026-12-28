<?php

namespace App\Modules\Companies\Enums;

/** Each reason is lifted on its own; the membership returns once none is left. */
enum SuspensionReason: string
{
    case MarketplaceInactive = 'marketplace_inactive';
    case MarketplaceLmsBlocked = 'marketplace_lms_blocked';
    case RemovedByCompany = 'removed_by_company';
    case BlockedByPlatform = 'blocked_by_platform';
}
