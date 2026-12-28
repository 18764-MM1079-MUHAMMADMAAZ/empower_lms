<?php

namespace App\Modules\Integrations\Marketplace\Models;

use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One attempt at one call. It holds codes and times only: no payloads, IDs of people or tokens. */
#[Fillable(['correlation_id', 'direction', 'operation', 'attempt', 'http_status', 'duration_ms', 'error_code'])]
class IntegrationLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    private const KEEP_DAYS = 90;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['error_code' => MarketplaceFailure::class];
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
