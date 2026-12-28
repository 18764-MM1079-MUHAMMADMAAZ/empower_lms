<?php

namespace App\Modules\Integrations\Marketplace\Enums;

enum ProvisioningStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';

    /** A rule said no. Nothing is broken. */
    case Refused = 'refused';

    /** It could not be finished and somebody has to look at it. */
    case Failed = 'failed';
}
