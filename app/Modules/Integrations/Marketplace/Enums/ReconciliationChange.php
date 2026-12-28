<?php

namespace App\Modules\Integrations\Marketplace\Enums;

enum ReconciliationChange: string
{
    case Added = 'added';
    case Updated = 'updated';
    case Missing = 'missing';
    case Restored = 'restored';
    case PracticeChanged = 'practice_changed';
    case UserChanged = 'user_changed';

    // Never settled automatically.
    case AnotherCompany = 'another_company';
    case Differs = 'differs';
    case RevokedReturned = 'revoked_returned';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Added => 'New package',
            self::Updated => 'Package brought up to date',
            self::Missing => 'Package no longer listed',
            self::Restored => 'Package listed again',
            self::PracticeChanged => 'Practice brought up to date',
            self::UserChanged => 'Person brought up to date',
            self::AnotherCompany => 'Package belongs to another practice in the LMS',
            self::Differs => 'Same version, but different content',
            self::RevokedReturned => 'Revoked package was reported again',
            self::Failed => 'Could not be saved',
        };
    }

    public function isUnresolved(): bool
    {
        return in_array($this, [self::AnotherCompany, self::Differs, self::RevokedReturned, self::Failed], true);
    }
}
