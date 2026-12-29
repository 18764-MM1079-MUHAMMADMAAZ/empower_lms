<?php

namespace App\Modules\Policies\Models;

use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\CourseStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something that everyone of a practice reads and confirms. Without an owner it is from Empower, for all practices. */
class Policy extends Model
{
    /** The private disk for uploads. */
    public const string DISK = 'lessons';

    protected $attributes = ['status' => 'draft'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => CourseStatus::class, 'needed_since' => 'datetime'];
    }

    /**
     * What the people of this practice are asked to confirm now.
     *
     * @param  Builder<Policy>  $query
     */
    #[Scope]
    protected function inForceFor(Builder $query, Company $company): void
    {
        $query->where('policies.status', CourseStatus::Published)->where(fn (Builder $owner) => $owner->whereNull('owner_company_id')->orWhere('owner_company_id', $company->id));
    }

    /** @return HasMany<PolicyVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'owner_company_id');
    }

    /** What people read now. */
    public function current(): ?PolicyVersion
    {
        return $this->current_version === null ? null : $this->versions()->where('number', $this->current_version)->firstOrFail();
    }

    /** Whether admins have changed something that people do not see yet. */
    public function isAheadOfPeople(): bool
    {
        $current = $this->current();

        return $current === null || $current->only(['title', 'body', 'file_path']) !== $this->only(['title', 'body', 'file_path']);
    }
}
