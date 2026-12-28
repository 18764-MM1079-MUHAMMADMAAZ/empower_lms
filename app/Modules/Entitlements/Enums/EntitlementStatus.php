<?php

namespace App\Modules\Entitlements\Enums;

/** What the Marketplace decided. An active entitlement also needs its dates to include today. */
enum EntitlementStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Expired = 'expired';

    /** Final. Buying again makes a new entitlement. */
    case Revoked = 'revoked';
}
