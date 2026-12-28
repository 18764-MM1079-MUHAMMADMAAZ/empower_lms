<?php

namespace App\Modules\Integrations\Marketplace\Data;

/** Every entitlement of the Marketplace at one moment. MarketplaceClient makes it only when it is complete. */
final readonly class EntitlementList
{
    /** @param  array<string, PracticeRecord>  $entries  by entitlement ID, each with that one entitlement */
    public function __construct(public string $snapshotId, public array $entries) {}
}
