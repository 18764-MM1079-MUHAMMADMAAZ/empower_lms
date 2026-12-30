<?php

namespace App\Modules\Enrollments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Data\CourseDates;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Enrollments\Jobs\ApplyAllRules;
use App\Modules\Enrollments\Jobs\ApplyCompanyRules;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Platform admins keep the rules of Empower, a Practice Admin those of the own practice. */
class ManageRules
{
    public function __construct(private readonly CourseAccess $access, private readonly AuditLogger $audit) {}

    /**
     * Checks a rule for each course without saving it, for the preview and for create().
     *
     * @param  array{partner: string|null, state_code: string|null, training_role_id: int|null, effect: RuleEffect, effective_from: string|null, effective_until: string|null, due_days?: int|null}  $conditions
     * @param  list<int>  $courseIds
     * @return non-empty-list<CourseAssignmentRule>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function draft(?int $companyId, array $conditions, array $courseIds, User $by): array
    {
        $this->access->authorize($by, $companyId, PlatformPermission::Rules);

        if ($companyId === null && $conditions['effect'] === RuleEffect::Exclude) {
            throw ValidationException::withMessages(['ruleEffect' => 'Only a practice can leave out a course.']);
        }

        if ($conditions['training_role_id'] !== null && TrainingRole::query()->where('is_active', true)->whereKey($conditions['training_role_id'])->doesntExist()) {
            throw ValidationException::withMessages(['role' => 'Choose a training role.']);
        }

        $courses = $this->courses($companyId)->whereKey(array_unique($courseIds))->orderBy('title')->get();

        if ($courses->isEmpty() || $courses->count() !== count(array_unique($courseIds))) {
            throw ValidationException::withMessages(['courses' => 'Choose courses from the list.']);
        }

        // A practice has one partner and one state, so its own rules do not name them.
        $conditions = [...$conditions, 'due_days' => $conditions['effect'] === RuleEffect::Exclude ? null : new CourseDates(dueDays: $conditions['due_days'] ?? null)->dueDays, 'company_id' => $companyId, ...($companyId === null ? [] : ['partner' => null, 'state_code' => null])];
        $this->refuseDoubles($conditions, $courses);

        return $courses->map(fn (Course $course): CourseAssignmentRule => (new CourseAssignmentRule)->forceFill([...$conditions, 'course_id' => $course->id]))->values()->all();
    }

    /**
     * @param  array{partner: string|null, state_code: string|null, training_role_id: int|null, effect: RuleEffect, effective_from: string|null, effective_until: string|null, due_days?: int|null}  $conditions
     * @param  list<int>  $courseIds
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(?int $companyId, array $conditions, array $courseIds, User $by): void
    {
        DB::transaction(function () use ($companyId, $conditions, $courseIds, $by): void {
            foreach ($this->draft($companyId, $conditions, $courseIds, $by) as $rule) {
                $rule->save();
                $this->audit->record(AuditAction::RuleCreated, $rule, $companyId, $by, after: $rule->only(['partner', 'state_code', 'training_role_id', 'course_id', 'effect', 'effective_from', 'effective_until', 'due_days']));
            }

            $this->applySoon($companyId);
        });
    }

    /** @throws AuthorizationException */
    public function turn(CourseAssignmentRule $rule, bool $isOn, User $by): void
    {
        DB::transaction(function () use ($rule, $isOn, $by): void {
            $rule = CourseAssignmentRule::query()->lockForUpdate()->findOrFail($rule->id);
            $this->access->authorize($by, $rule->company_id, PlatformPermission::Rules);

            if ($rule->is_active === $isOn) {
                return;
            }

            $rule->forceFill(['is_active' => $isOn])->save();
            $this->audit->record(AuditAction::RuleTurned, $rule, $rule->company_id, $by, ['is_active' => ! $isOn], ['is_active' => $isOn]);

            // Turning off an exclusion can also give people a course.
            $this->applySoon($rule->company_id);
        });
    }

    /** @return Builder<Course> courses that a rule may name: also own drafts, which count once they are published. A practice sees no drafts of Empower and no courses closed to it. */
    public function courses(?int $companyId): Builder
    {
        return Course::query()->where('status', '!=', CourseStatus::Archived)
            ->when($companyId === null, fn (Builder $query) => $query->whereNull('owner_company_id'), fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->where('owner_company_id', $companyId)
                ->orWhereIn('id', Course::query()->availableTo(Company::query()->findOrFail($companyId))->select('courses.id'))));
    }

    /**
     * @param  array<string, mixed>  $conditions
     * @param  Collection<int, Course>  $courses
     *
     * @throws ValidationException
     */
    private function refuseDoubles(array $conditions, Collection $courses): void
    {
        $same = CourseAssignmentRule::query()->with('course')->where('is_active', true)->whereIn('course_id', $courses->modelKeys())->where('effect', $conditions['effect']);

        foreach (['company_id', 'partner', 'state_code', 'training_role_id', 'effective_from', 'effective_until'] as $field) {
            $same->where($field, $conditions[$field]);
        }

        if (($rules = $same->get())->isNotEmpty()) {
            throw ValidationException::withMessages(['courses' => 'The same rule exists already for: '.$rules->map(fn (CourseAssignmentRule $rule): string => $rule->course->title)->join(', ').'.']);
        }
    }

    private function applySoon(?int $companyId): void
    {
        $companyId === null ? ApplyAllRules::dispatch() : ApplyCompanyRules::dispatch($companyId);
    }
}
