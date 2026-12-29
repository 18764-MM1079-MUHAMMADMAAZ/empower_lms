<?php

namespace App\Modules\Enrollments\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Enrollments\Services\RuleMatcher;
use Illuminate\Support\Facades\DB;

/** Gives people the courses that the rules say they should have. It only adds, and can run any number of times. */
class ApplyAssignmentRules
{
    private const PEOPLE_AT_A_TIME = 200;

    public function __construct(private readonly RuleMatcher $matcher, private readonly AuditLogger $audit) {}

    public function forMember(CompanyMember $member): void
    {
        $this->apply($member->company_id, [$member->id]);
    }

    public function forCompany(Company $company): void
    {
        // In parts, so that the company is not locked for long.
        foreach ($company->members()->orderBy('id')->pluck('id')->chunk(self::PEOPLE_AT_A_TIME) as $ids) {
            $this->apply($company->id, $ids->values()->all());
        }
    }

    /** @param  list<int>  $memberIds */
    private function apply(int $companyId, array $memberIds): void
    {
        DB::transaction(function () use ($companyId, $memberIds): void {
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);

            if ($company->status !== CompanyStatus::Active) {
                return;
            }

            $members = $company->members()->with('user')->whereKey($memberIds)->get();
            $missing = $this->matcher->missing($company, $members);
            $wanted = Course::query()->whereKey(collect($missing)->flatMap(fn (array $courses): array => array_keys($courses))->unique())->get()->keyBy('id');
            $rows = [];

            foreach ($missing as $memberId => $courses) {
                foreach ($courses as $courseId => $rule) {
                    $rows[] = (new Enrollment)->forceFill([
                        'company_id' => $company->id,
                        'company_member_id' => $memberId,
                        'course_id' => $courseId,
                        'status' => EnrollmentStatus::Active,
                        'cycle' => 1,
                        'assignment_source' => AssignmentSource::Rule,
                        'assignment_rule_id' => $rule->id,
                        'enrolled_at' => now(),
                        'due_on' => $wanted[$courseId]->dueOn($rule->due_days),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])->getAttributes();
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                Enrollment::query()->insert($chunk);
            }

            foreach ($missing as $memberId => $courses) {
                $member = $members->find($memberId);
                $given = $wanted->only(array_keys($courses));
                $this->audit->record(AuditAction::RulesApplied, $member, $company->id, after: ['courses' => array_keys($courses)]);
                $member->user->notify(new EnrolledInCourses($company->id, $company->name, $given->pluck('title')->sort()->values()->all(), array_filter($given->mapWithKeys(fn (Course $course): array => [$course->title => $course->dueOn($courses[$course->id]->due_days)])->all())));
            }
        });
    }
}
