<?php

namespace App\Modules\Enrollments\Services;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use Illuminate\Database\Eloquent\Builder;

/** Shows whom new rules would enroll, as if they started today. It changes nothing. */
class RulePreview
{
    private const COMPANIES = 200;

    private const NAMES = 10;

    public function __construct(private readonly RuleMatcher $matcher) {}

    /**
     * @param  non-empty-list<CourseAssignmentRule>  $drafts  unsaved, equal except for the course
     * @return array{people: int, enrollments: int, practices: int, names: list<string>, isPartial: bool} partial when not every practice was looked at
     */
    public function for(array $drafts): array
    {
        $rule = $drafts[0];
        $companies = Company::query()->where('status', CompanyStatus::Active)
            ->when($rule->company_id !== null, fn (Builder $query) => $query->whereKey($rule->company_id))
            ->when($rule->partner !== null, fn (Builder $query) => $query->where('partner', $rule->partner))
            ->when($rule->state_code !== null, fn (Builder $query) => $query->where('state_code', $rule->state_code))
            ->whereHas('entitlements', fn (Builder $entitlement) => $entitlement->effective())
            ->whereHas('members', fn (Builder $member) => $member->where('membership_status', MembershipStatus::Active)
                ->when($rule->training_role_id !== null, fn (Builder $query) => $query->where('training_role_id', $rule->training_role_id)))
            ->orderBy('name')->orderBy('id')->limit(self::COMPANIES + 1)->get();
        $result = ['people' => 0, 'enrollments' => 0, 'practices' => 0, 'names' => [], 'isPartial' => $companies->count() > self::COMPANIES];

        foreach ($companies->take(self::COMPANIES) as $company) {
            $members = $company->members()->with('user')->where('membership_status', MembershipStatus::Active)
                ->when($rule->training_role_id !== null, fn (Builder $query) => $query->where('training_role_id', $rule->training_role_id))->get();
            $new = array_filter(array_map(
                fn (array $courses): int => count(array_filter($courses, fn (CourseAssignmentRule $source): bool => ! $source->exists)),
                $this->matcher->missing($company, $members, $drafts),
            ));

            $result['people'] += count($new);
            $result['enrollments'] += array_sum($new);
            $result['practices'] += $new === [] ? 0 : 1;

            foreach ($members->whereIn('id', array_keys($new))->take(self::NAMES - count($result['names'])) as $member) {
                $result['names'][] = $rule->company_id === null ? "{$member->user->name} ({$company->name})" : $member->user->name;
            }
        }

        return $result;
    }
}
