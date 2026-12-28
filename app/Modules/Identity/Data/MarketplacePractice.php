<?php

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Enums\MarketplacePartner;

final readonly class MarketplacePractice
{
    public function __construct(
        public MarketplacePartner $partner,
        public string $id,
        public string $name,
        public ?string $state,
    ) {}
}
