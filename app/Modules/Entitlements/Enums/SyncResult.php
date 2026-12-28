<?php

namespace App\Modules\Entitlements\Enums;

enum SyncResult: string
{
    case Applied = 'applied';

    /** The LMS already has this version or a newer one. */
    case AlreadyKnown = 'already_known';

    /** The entitlement was revoked, which is final. */
    case RefusedRevoked = 'refused_revoked';
}
