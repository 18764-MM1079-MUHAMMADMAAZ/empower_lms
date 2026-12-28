<?php

namespace App\Modules\Integrations\Marketplace\Models;

use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One signed message from the Marketplace. Failed ones are kept until somebody has dealt with them. */
class WebhookEvent extends Model
{
    use MassPrunable;

    private const int KEEP_DAYS = 90;

    protected $hidden = ['payload'];

    protected $attributes = ['attempts' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'status' => WebhookStatus::class, 'received_at' => 'datetime', 'processed_at' => 'datetime'];
    }

    /** Failed, or waiting for longer than all automatic tries take: its job was lost. */
    public function canRetry(): bool
    {
        return $this->status === WebhookStatus::Failed || ($this->status === WebhookStatus::Received && $this->updated_at->lt(now()->subHours(2)));
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->whereIn('status', [WebhookStatus::Processed, WebhookStatus::Ignored])->where('received_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
