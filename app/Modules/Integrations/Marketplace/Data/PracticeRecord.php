<?php

namespace App\Modules\Integrations\Marketplace\Data;

use App\Modules\Entitlements\Data\EntitlementState;
use App\Modules\Entitlements\Enums\AccessScope;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Identity\Data\MarketplacePractice;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use Carbon\CarbonImmutable;

/**
 * A practice and everything it bought. Anything that does not follow the contract is refused as a
 * whole: guessing could give access that was not paid for, or take away access that was.
 */
final readonly class PracticeRecord
{
    /** @param  list<EntitlementState>  $entitlements */
    public function __construct(public MarketplacePractice $practice, public array $entitlements) {}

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

        $state = self::optionalText($practice, 'state');

        return new self(
            new MarketplacePractice(
                MarketplacePartner::tryFrom(self::text($practice, 'partner')) ?? self::invalid('partner'),
                self::text($practice, 'id'),
                self::text($practice, 'name'),
                $state === null || preg_match('/\A[A-Z]{2}\z/', $state) === 1 ? $state : self::invalid('state'),
            ),
            array_map(self::entitlement(...), $entitlements),
        );
    }

    /** @throws MarketplaceRequestFailed */
    private static function entitlement(mixed $item): EntitlementState
    {
        if (! is_array($item)) {
            self::invalid('entitlement');
        }

        $version = $item['version'] ?? null;

        return new EntitlementState(
            externalId: self::text($item, 'entitlement_id'),
            version: is_int($version) && $version > 0 ? $version : self::invalid('version'),
            status: EntitlementStatus::tryFrom(self::text($item, 'status')) ?? self::invalid('status'),
            startsAt: self::date(self::text($item, 'starts_at'), 'starts_at'),
            endsAt: ($endsAt = self::optionalText($item, 'ends_at')) === null ? null : self::date($endsAt, 'ends_at'),
            orderId: self::optionalText($item, 'order_id'),
            product: self::optionalText($item, 'product', 50),
            scope: AccessScope::tryFrom(self::text($item, 'access_scope')) ?? self::invalid('access_scope'),
        );
    }

    /** @throws MarketplaceRequestFailed */
    private static function date(string $value, string $field): CarbonImmutable
    {
        // A date without a time zone could mean a different moment to each side.
        $hasZone = preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})\z/', $value) === 1;
        [$year, $month, $day] = array_map(intval(...), explode('-', substr($value, 0, 10)) + [0, 0, 0]);

        return $hasZone && checkdate($month, $day, $year) ? CarbonImmutable::parse($value) : self::invalid($field);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MarketplaceRequestFailed
     */
    private static function text(array $data, string $key, int $max = 255): string
    {
        return self::optionalText($data, $key, $max) ?? self::invalid($key);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MarketplaceRequestFailed
     */
    private static function optionalText(array $data, string $key, int $max = 255): ?string
    {
        $value = $data[$key] ?? null;

        if ($value === null) {
            return null;
        }

        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= $max ? trim($value) : self::invalid($key);
    }

    /** @throws MarketplaceRequestFailed */
    private static function invalid(string $field): never
    {
        throw new MarketplaceRequestFailed(MarketplaceFailure::InvalidResponse, $field);
    }
}
