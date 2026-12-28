<?php

namespace App\Modules\Enrollments\Enums;

/** What an upload does with one row of the file. */
enum UploadOutcome: string
{
    case Error = 'error';
    case Invite = 'invite';
    case InviteAgain = 'invite_again';
    case Enroll = 'enroll';
    case Nothing = 'nothing';

    public function label(): string
    {
        return match ($this) {
            self::Error => 'Needs fixing',
            self::Invite => 'Will be invited',
            self::InviteAgain => 'Invited again',
            self::Enroll => 'Will be enrolled',
            self::Nothing => 'No change',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Error => 'danger',
            self::Invite, self::InviteAgain => 'info',
            self::Enroll => 'success',
            self::Nothing => 'neutral',
        };
    }
}
