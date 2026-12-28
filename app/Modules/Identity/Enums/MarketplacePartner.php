<?php

namespace App\Modules\Identity\Enums;

/** Where a practice comes from. Practice IDs are only unique within one partner. */
enum MarketplacePartner: string
{
    case TalkEhr = 'talkehr';
    case CareCloud = 'cch';
    case Marketplace = 'marketplace';

    public function label(): string
    {
        return match ($this) {
            self::TalkEhr => 'talkEHR',
            self::CareCloud => 'CareCloud',
            self::Marketplace => 'Marketplace',
        };
    }
}
