<?php

namespace App\Modules\Entitlements\Models;

use App\Modules\Companies\Models\Company;
use App\Modules\Entitlements\Enums\AccessScope;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use Database\Factories\CompanyEntitlementFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The LMS copy of one purchase. Only SyncEntitlement writes it, so nothing here is fillable. */
#[UseFactory(CompanyEntitlementFactory::class)]
class CompanyEntitlement extends Model
{
    /** @use HasFactory<CompanyEntitlementFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_scope' => AccessScope::class,
            'status' => EntitlementStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'external_version' => 'integer',
            'last_synced_at' => 'immutable_datetime',
            'missing_since' => 'immutable_datetime',
        ];
    }

    /**
     * Entitlements that give access at this moment: active, started, not ended and still listed.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function effective(Builder $query): void
    {
        $query->where('status', EntitlementStatus::Active)->whereNull('missing_since')
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $end) => $end->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
