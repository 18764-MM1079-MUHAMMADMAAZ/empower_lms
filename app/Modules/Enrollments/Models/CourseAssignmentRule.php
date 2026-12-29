<?php

namespace App\Modules\Enrollments\Models;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Roles\Models\TrainingRole;
use App\Support\LocalTime;
use Database\Factories\CourseAssignmentRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Says who gets which course by itself. An empty condition means "any". The conditions never change
 * after saving, so that an old enrollment still shows why it was made; a new rule takes its place.
 */
#[UseFactory(CourseAssignmentRuleFactory::class)]
class CourseAssignmentRule extends Model
{
    /** @use HasFactory<CourseAssignmentRuleFactory> */
    use HasFactory;

    protected $attributes = [
        'company_id' => null, 'partner' => null, 'state_code' => null, 'training_role_id' => null,
        'is_active' => true, 'effective_from' => null, 'effective_until' => null, 'due_days' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'partner' => MarketplacePartner::class,
            'effect' => RuleEffect::class,
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }

    /**
     * Turned on, and within its dates today.
     *
     * @param  Builder<CourseAssignmentRule>  $query
     */
    #[Scope]
    protected function inEffect(Builder $query): void
    {
        $today = LocalTime::today();

        $query->where('is_active', true)
            ->where(fn (Builder $from) => $from->whereNull('effective_from')->orWhere('effective_from', '<=', $today))
            ->where(fn (Builder $until) => $until->whereNull('effective_until')->orWhere('effective_until', '>=', $today));
    }

    /**
     * The practice's own rules and those of Empower that reach it.
     *
     * @param  Builder<CourseAssignmentRule>  $query
     */
    #[Scope]
    protected function reaching(Builder $query, Company $company): void
    {
        $query->where(fn (Builder $owner) => $owner->whereNull('company_id')->orWhere('company_id', $company->id))
            ->where(fn (Builder $partner) => $partner->whereNull('partner')->orWhere('partner', $company->partner))
            // A practice whose state is not known gets only the rules for every state.
            ->where(fn (Builder $state) => $state->whereNull('state_code')->orWhere('state_code', $company->state_code ?? ''));
    }

    public function matchesMember(CompanyMember $member): bool
    {
        return $this->training_role_id === null || $this->training_role_id === $member->training_role_id;
    }

    /**
     * Which rule is recorded when several give the same course; the lowest wins. A practice's own
     * rule comes first, then the one with more conditions, then the oldest.
     *
     * @return array{int, int, int}
     */
    public function precedence(): array
    {
        return [
            $this->company_id === null ? 1 : 0,
            -count(array_filter([$this->partner, $this->state_code, $this->training_role_id])),
            $this->id ?? PHP_INT_MAX,
        ];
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

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
