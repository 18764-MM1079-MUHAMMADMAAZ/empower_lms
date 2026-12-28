<?php

namespace App\Modules\Integrations\Marketplace\Enums;

enum ProvisioningRefusal: string
{
    case UnknownPractice = 'unknown_practice';
    case NoPackage = 'no_package';
    case InvitationNeeded = 'invitation_needed';
    case InvitationUnusable = 'invitation_unusable';
    case PracticeSuspended = 'practice_suspended';
    case UserBlocked = 'user_blocked';

    public function canAskToJoin(): bool
    {
        return $this === self::InvitationNeeded || $this === self::InvitationUnusable;
    }

    public function message(): string
    {
        return match ($this) {
            self::UnknownPractice => 'Empower Marketplace has no training information for your practice. Please contact Empower support.',
            self::NoPackage => 'Your practice has no active training package. Once it has one, sign in again.',
            self::InvitationNeeded => 'Your practice already uses Empower LMS. If you got an invitation by email, open its link. Otherwise you can ask to join.',
            self::InvitationUnusable => 'Your invitation was used, cancelled or is too old. You can ask to join instead.',
            self::PracticeSuspended => 'Your practice is suspended in Empower LMS. Please contact Empower support.',
            self::UserBlocked => 'Your access to Empower LMS is turned off. Please contact Empower support.',
        };
    }
}
