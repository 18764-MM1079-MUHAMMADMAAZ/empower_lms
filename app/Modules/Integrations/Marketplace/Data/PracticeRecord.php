<?php

namespace App\Modules\Integrations\Marketplace\Data;

use App\Modules\Entitlements\Data\EntitlementState;
use App\Modules\Entitlements\Enums\AccessScope;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Identity\Data\MarketplacePractice;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;

/**
 * A practice and everything it bought. Anything that does not follow the contract is refused as a
 * whole: guessing could give access that was not paid for, or take away access that was.
 */
final readonly class PracticeRecord
{
    use ReadsContract;

    /**
     * @param  list<EntitlementState>  $entitlements
     * @param  int|null  $version  of the name and state; events have it, the lookup need not
     */
    public function __construct(public MarketplacePractice $practice, public array $entitlements, public ?int $version = null) {}

    /** @throws MarketplaceRequestFailed */
    public static function fromResponse(mixed $body): self
    {
        $practice = is_array($body) ? ($body['practice'] ?? null) : null;
        $entitlements = is_array($body) ? ($body['entitlements'] ?? null) : null;

        if (! is_array($practice)) {
            self::invalid('practice');
        }

        if (! is_array($entitlements) || ! array_is_list($entitlements)) {
            self::invalid('entitlements');
        }

        return new self(self::practice($practice), array_map(self::entitlement(...), $entitlements), isset($practice['version']) ? self::version($practice) : null);
    }

    /**
     * @param  array<string, mixed>  $practice
     *
     * @throws MarketplaceRequestFailed
     */
    public static function practice(array $practice): MarketplacePractice
    {
        $state = self::optionalText($practice, 'state');

        return new MarketplacePractice(
            MarketplacePartner::tryFrom(self::text($practice, 'partner')) ?? self::invalid('partner'),
            self::text($practice, 'id'),
            self::text($practice, 'name'),
            $state === null || preg_match('/\A[A-Z]{2}\z/', $state) === 1 ? $state : self::invalid('state'),
        );
    }

    /** @throws MarketplaceRequestFailed */
    public static function entitlement(mixed $item): EntitlementState
    {
        if (! is_array($item)) {
            self::invalid('entitlement');
        }

        return new EntitlementState(
            externalId: self::text($item, 'entitlement_id'),
            version: self::version($item),
            status: EntitlementStatus::tryFrom(self::text($item, 'status')) ?? self::invalid('status'),
            startsAt: self::date(self::text($item, 'starts_at'), 'starts_at'),
            endsAt: ($endsAt = self::optionalText($item, 'ends_at')) === null ? null : self::date($endsAt, 'ends_at'),
            orderId: self::optionalText($item, 'order_id'),
            product: self::optionalText($item, 'product', 50),
            scope: AccessScope::tryFrom(self::text($item, 'access_scope')) ?? self::invalid('access_scope'),
        );
    }
}
