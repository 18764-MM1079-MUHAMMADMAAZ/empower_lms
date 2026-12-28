<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Roles\Models\TrainingRole;
use Database\Factories\JoinRequestFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone of the practice, confirmed by the Marketplace, who was not invited and asks to be let in. */
#[UseFactory(JoinRequestFactory::class)]
class JoinRequest extends Model
{
    /** @use HasFactory<JoinRequestFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => JoinRequestStatus::class,
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public static function of(MarketplaceIdentity $identity): ?self
    {
        if ($identity->practice === null) {
            return null;
        }

        return self::query()
            ->where('external_user_id', $identity->subject)
            ->whereHas('company', fn (Builder $company) => $company
                ->where('partner', $identity->practice->partner)->where('external_practice_id', $identity->practice->id))
            ->first();
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<TrainingRole, $this> */
    public function trainingRole(): BelongsTo
    {
        return $this->belongsTo(TrainingRole::class);
    }
}
