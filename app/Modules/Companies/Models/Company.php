<?php

namespace App\Modules\Companies\Models;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Policies\CompanyPolicy;
use App\Modules\Departments\Models\Cohort;
use App\Modules\Departments\Models\Department;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Identity\Enums\MarketplacePartner;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A practice, identified by its partner together with the partner's practice ID. */
#[Fillable(['name', 'slug', 'partner', 'external_practice_id', 'state_code', 'state_source'])]
#[UsePolicy(CompanyPolicy::class)]
#[UseFactory(CompanyFactory::class)]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /** The private disk for uploads. */
    public const string LOGO_DISK = 'lessons';

    protected $attributes = ['status' => 'active', 'shows_leaderboard' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'partner' => MarketplacePartner::class,
            'status' => CompanyStatus::class,
            'initial_admin_assigned_at' => 'datetime',
            'external_version' => 'integer',
            'shows_leaderboard' => 'boolean',
        ];
    }

    /** @return HasMany<CompanyMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    /** Null without a logo. Changes with the picture, so browsers can keep a picture without ever showing an old one. */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : route('practice-logo', ['company' => $this, 'v' => substr(hash('sha256', $this->logo_path), 0, 12)]);
    }

    /** @return HasMany<Invitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /** @return HasMany<JoinRequest, $this> */
    public function joinRequests(): HasMany
    {
        return $this->hasMany(JoinRequest::class);
    }

    /** @return HasMany<CompanyEntitlement, $this> */
    public function entitlements(): HasMany
    {
        return $this->hasMany(CompanyEntitlement::class);
    }

    /** @return HasMany<Cohort, $this> */
    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class);
    }

    /** @return HasMany<Department, $this> */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }
}
