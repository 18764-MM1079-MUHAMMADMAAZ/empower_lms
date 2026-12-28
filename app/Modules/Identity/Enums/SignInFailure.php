<?php

namespace App\Modules\Identity\Enums;

/** Why a sign-in stopped. The value is safe to log; the message is what the person sees. */
enum SignInFailure: string
{
    case NotConfigured = 'not_configured';
    case StateMismatch = 'state_mismatch';
    case Refused = 'refused_by_marketplace';
    case Unavailable = 'marketplace_unavailable';
    case CodeRejected = 'code_rejected';
    case InvalidToken = 'invalid_token';
    case MissingClaims = 'missing_claims';
    case Blocked = 'user_blocked';

    public function message(): string
    {
        return match ($this) {
            self::NotConfigured => 'Sign-in is not available yet. Please contact Empower support.',
            self::StateMismatch, self::CodeRejected => 'This sign-in expired or was already used. Please sign in again.',
            self::Refused => 'Empower Marketplace did not allow this sign-in. If you think this is a mistake, contact Empower support.',
            self::Unavailable => 'Empower Marketplace is not responding. Please try again in a few minutes.',
            self::Blocked => 'Your access to Empower LMS is turned off. Please contact Empower support.',
            self::InvalidToken => 'We could not confirm this sign-in. Please sign in again.',
            self::MissingClaims => 'Empower Marketplace did not tell us which practice you work in. Please contact Empower support.',
        };
    }

    public function httpStatus(): int
    {
        return match ($this) {
            self::NotConfigured, self::Unavailable => 503,
            default => 403,
        };
    }
}
