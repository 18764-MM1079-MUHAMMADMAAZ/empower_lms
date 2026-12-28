<?php

namespace App\Modules\Enrollments\Services;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use Illuminate\Database\Eloquent\Collection;

/**
 * Works out which courses the rules still have to give. All matching rules add up; a practice's own
 * "do not enroll" rule wins over any of them. A course that someone ever had, finished or was
 * withdrawn from is not given again: that is a manager's decision.
 */
class RuleMatcher
{
    /**
     * @param  Collection<int, CompanyMember>  $members  of this company
     * @param  list<CourseAssignmentRule>  $drafts  rules that are not saved yet and reach this company
     * @return array<int, array<int, CourseAssignmentRule>> by member ID and course ID, the rule that gives the course
     */
    public function missing(Company $company, Collection $members, array $drafts = []): array
    {
        $members = $members->filter->isActive();

        if ($members->isEmpty() || $company->entitlements()->effective()->doesntExist()) {
            return [];
        }

        $rules = CourseAssignmentRule::query()->inEffect()->reaching($company)->get()->concat($drafts)
            ->sortBy(fn (CourseAssignmentRule $rule): array => $rule->precedence())->values();
        $available = Course::query()->availableTo($company)->whereKey($rules->pluck('course_id')->unique())->pluck('id')->all();
        $had = Enrollment::query()->whereIn('company_member_id', $members->modelKeys())->whereIn('course_id', $available)
            ->get(['company_member_id', 'course_id'])->groupBy('company_member_id')->map->pluck('course_id');
        $missing = [];

        foreach ($members as $member) {
            [$excluded, $assigned] = $rules->filter->matchesMember($member)
                ->partition(fn (CourseAssignmentRule $rule): bool => $rule->effect === RuleEffect::Exclude);

            $courses = $assigned->whereIn('course_id', $available)
                ->whereNotIn('course_id', $excluded->pluck('course_id'))
                ->whereNotIn('course_id', $had->get($member->id) ?? [])
                ->unique('course_id')->keyBy('course_id')->all();

            if ($courses !== []) {
                $missing[$member->id] = $courses;
            }
        }

        return $missing;
    }
}
