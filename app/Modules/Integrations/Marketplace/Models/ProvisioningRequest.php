<?php

namespace App\Modules\Integrations\Marketplace\Models;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningRefusal;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attempt by a person to join their practice in the LMS. */
class ProvisioningRequest extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'partner' => MarketplacePartner::class,
            'claims' => 'array',
            'role_source' => TrainingRoleSource::class,
            'status' => ProvisioningStatus::class,
            'refusal' => ProvisioningRefusal::class,
            'completed_at' => 'datetime',
        ];
    }

    public static function pendingKey(MarketplaceIdentity $identity): string
    {
        return hash('sha256', json_encode([$identity->subject, $identity->practice->partner->value, $identity->practice->id], JSON_THROW_ON_ERROR));
    }

    /** The person's latest request for the practice they signed in with. */
    public static function latestFor(MarketplaceIdentity $identity): ?self
    {
        return self::query()
            ->where('external_user_id', $identity->subject)
            ->where('partner', $identity->practice->partner)
            ->where('external_practice_id', $identity->practice->id)
            ->latest('id')->first();
    }

    /** Failed requests keep their claims, because a platform admin can try them again. */
    public function finish(ProvisioningStatus $status, ?ProvisioningRefusal $refusal = null): void
    {
        $this->forceFill([
            'status' => $status,
            'refusal' => $refusal,
            'pending_key' => null,
            'completed_at' => now(),
            'claims' => $status === ProvisioningStatus::Failed ? $this->claims : null,
        ])->save();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Invitation, $this> */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    /** @return BelongsTo<TrainingRole, $this> */
    public function trainingRole(): BelongsTo
    {
        return $this->belongsTo(TrainingRole::class);
    }
}
