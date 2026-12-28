<?php

namespace App\Modules\Integrations\Marketplace\Models;

use App\Models\User;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One comparison of the LMS with the Marketplace. */
class ReconciliationRun extends Model
{
    protected $attributes = ['counts' => '{}'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => ReconciliationStatus::class, 'is_dry_run' => 'boolean', 'counts' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return HasMany<ReconciliationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReconciliationItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
