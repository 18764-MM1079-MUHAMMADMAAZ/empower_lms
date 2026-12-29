<?php

namespace App\Modules\Companies\Models;

use App\Models\User;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Policies\CompanyMemberPolicy;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Models\TrainingRole;
use Database\Factories\CompanyMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person's place in one company. It is suspended, never deleted. */
#[Fillable(['partner_role_raw', 'joined_at'])]
#[UsePolicy(CompanyMemberPolicy::class)]
#[UseFactory(CompanyMemberFactory::class)]
class CompanyMember extends Model
{
    /** @use HasFactory<CompanyMemberFactory> */
    use HasFactory;

    protected $attributes = ['membership_status' => 'active', 'has_arrived' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'membership_status' => MembershipStatus::class,
            'role_source' => TrainingRoleSource::class,
            'joined_at' => 'datetime',
            'has_arrived' => 'boolean',
            'is_partner_admin' => 'boolean',
        ];
    }

    public function isActive(): bool
    {
        return $this->membership_status === MembershipStatus::Active;
    }

    /** The partner sent a job the LMS has no training role for, so someone else had to choose one. */
    public function hasUnknownPartnerJob(): bool
    {
        return $this->partner_role_raw !== null && in_array($this->role_source, [TrainingRoleSource::User, TrainingRoleSource::Manager], true);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<TrainingRole, $this> */
    public function trainingRole(): BelongsTo
    {
        return $this->belongsTo(TrainingRole::class);
    }

    /** @return HasMany<MembershipSuspension, $this> */
    public function suspensions(): HasMany
    {
        return $this->hasMany(MembershipSuspension::class);
    }
}
