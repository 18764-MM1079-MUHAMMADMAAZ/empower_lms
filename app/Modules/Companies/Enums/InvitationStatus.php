<?php

namespace App\Modules\Companies\Enums;

/** An open invitation can still have expired; see Invitation::isUsable(). */
enum InvitationStatus: string
{
    case Open = 'open';
    case Accepted = 'accepted';
    case Cancelled = 'cancelled';
}
