<?php

namespace App\Modules\Entitlements\Data;

use App\Modules\Entitlements\Enums\AccessScope;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use DateTimeInterface;

/** The full state of one entitlement at one version, as the Marketplace reports it. */
final readonly class EntitlementState
{
    public function __construct(
        public string $externalId,
        public int $version,
        public EntitlementStatus $status,
        public DateTimeInterface $startsAt,
        public ?DateTimeInterface $endsAt = null,
        public ?string $orderId = null,
        public ?string $product = null,
        public AccessScope $scope = AccessScope::PracticeWide,
    ) {}
}
