<?php

namespace App\Modules\Companies\Enums;

enum JoinRequestStatus: string
{
    case Open = 'open';
    case Approved = 'approved';
    case Declined = 'declined';
}
