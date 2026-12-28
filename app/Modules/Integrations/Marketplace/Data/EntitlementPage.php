<?php

namespace App\Modules\Integrations\Marketplace\Data;

use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;

final readonly class EntitlementPage
{
    use ReadsContract;

    /** @param  list<PracticeRecord>  $entries  each with one entitlement */
    public function __construct(public string $snapshotId, public int $total, public ?string $nextCursor, public array $entries) {}

    /** @throws MarketplaceRequestFailed */
    public static function fromResponse(mixed $body): self
    {
        $entries = is_array($body) ? ($body['entitlements'] ?? null) : null;

        if (! is_array($entries) || ! array_is_list($entries)) {
            self::invalid('entitlements');
        }

        // Without the key it would be unclear whether this is the last page.
        if (! array_key_exists('next_cursor', $body)) {
            self::invalid('next_cursor');
        }

        $total = $body['total'] ?? null;

        return new self(
            snapshotId: self::text($body, 'snapshot_id', 100),
            total: is_int($total) && $total >= 0 ? $total : self::invalid('total'),
            nextCursor: self::optionalText($body, 'next_cursor', 1000),
            entries: array_map(fn (mixed $entry): PracticeRecord => PracticeRecord::fromResponse(['practice' => $entry['practice'] ?? null, 'entitlements' => [$entry]]), $entries),
        );
    }
}
