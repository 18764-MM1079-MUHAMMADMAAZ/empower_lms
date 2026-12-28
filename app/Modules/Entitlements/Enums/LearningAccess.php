<?php

namespace App\Modules\Entitlements\Enums;

/** The answer to "may this user learn in this company now?", with the first reason why not. */
enum LearningAccess: string
{
    case Allowed = 'allowed';
    case UserBlocked = 'user_blocked';
    case NotAMember = 'not_a_member';
    case MembershipSuspended = 'membership_suspended';
    case CompanySuspended = 'company_suspended';
    case NoEntitlement = 'no_entitlement';

    public function isAllowed(): bool
    {
        return $this === self::Allowed;
    }

    public function message(): string
    {
        return match ($this) {
            self::Allowed => '',
            self::UserBlocked => 'Your access to Empower LMS is turned off. Please contact Empower support.',
            self::NotAMember => 'You are not a member of this practice.',
            self::MembershipSuspended => 'Your place in this practice is suspended. Please ask your practice\'s admin.',
            self::CompanySuspended => 'This practice is suspended. Please contact Empower support.',
            self::NoEntitlement => 'This practice has no active training package. Your training records are kept. Please ask your practice\'s admin.',
        };
    }
}
