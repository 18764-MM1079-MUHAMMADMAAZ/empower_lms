<?php

namespace App\Modules\Integrations\Marketplace\Data;

use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use Carbon\CarbonImmutable;

/** Strict readers for what the Marketplace sends. They name the wrong field, never its content. */
trait ReadsContract
{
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

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MarketplaceRequestFailed
     */
    private static function version(array $data): int
    {
        $version = $data['version'] ?? null;

        return is_int($version) && $version > 0 ? $version : self::invalid('version');
    }
}
