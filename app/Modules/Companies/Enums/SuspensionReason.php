<?php

namespace App\Modules\Companies\Enums;

/** Each reason is lifted on its own; the membership returns once none is left. */
enum SuspensionReason: string
{
    case MarketplaceInactive = 'marketplace_inactive';
    case MarketplaceLmsBlocked = 'marketplace_lms_blocked';
    case RemovedByCompany = 'removed_by_company';
    case BlockedByPlatform = 'blocked_by_platform';

    public function label(): string
    {
        return match ($this) {
            self::MarketplaceInactive => 'Marketplace account turned off',
            self::MarketplaceLmsBlocked => 'LMS access turned off in the Marketplace',
            self::RemovedByCompany => 'Suspended by the practice',
            self::BlockedByPlatform => 'Suspended by Empower',
        };
    }
}
