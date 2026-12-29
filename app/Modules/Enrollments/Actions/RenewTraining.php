<?php

namespace App\Modules\Enrollments\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\TrainingToRepeat;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Enrolls people again before a finished course is no longer valid, if the course says so. The earlier
 * training and its certificate stay. Whoever was withdrawn from the repeat is left alone.
 */
class RenewTraining
{
    private const int AT_A_TIME = 200;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Company $company): void
    {
        // In parts, so that the company is not locked for long. What is done is not found again.
        while ($this->some($company->id) === self::AT_A_TIME) {
            continue;
        }
    }

    private function some(int $companyId): int
    {
        return DB::transaction(function () use ($companyId): int {
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);
            $ending = Enrollment::query()->select('enrollments.*')->with(['member.user', 'course'])->where('enrollments.company_id', $company->id)->latestCycle()
                ->where('enrollments.status', EnrollmentStatus::Completed)->whereNotNull('enrollments.expires_on')
                ->join('courses', 'courses.id', '=', 'enrollments.course_id')->whereRaw('enrollments.expires_on <= date_add(?, interval courses.renew_days day)', [LocalTime::today()])
                ->whereIn('enrollments.course_id', Course::query()->availableTo($company)->select('courses.id'))
                ->whereRelation('member', 'membership_status', MembershipStatus::Active)
                ->whereNotIn('enrollments.id', $this->leftOut($company))
                ->orderBy('enrollments.id')->limit(self::AT_A_TIME)->get();

            $ending->groupBy('company_member_id')->each(fn (Collection $enrollments) => $this->renew($company, $enrollments));

            return $ending->count();
        });
    }

    /** @param  Collection<int, Enrollment>  $enrollments  of one person */
    private function renew(Company $company, Collection $enrollments): void
    {
        $courses = [];

        foreach ($enrollments as $enrollment) {
            $end = $enrollment->expires_on->toDateString();
            $isPast = $end < LocalTime::today();
            // Until the old one ends. If that has passed, they get the usual time.
            $dueOn = $isPast ? LocalTime::now()->addDays($enrollment->course->due_days ?? $enrollment->course->renew_days)->toDateString() : $end;
            $next = (new Enrollment)->forceFill([
                'company_id' => $company->id, 'company_member_id' => $enrollment->company_member_id, 'course_id' => $enrollment->course_id,
                'status' => EnrollmentStatus::Active, 'cycle' => $enrollment->cycle + 1, 'assignment_source' => AssignmentSource::Renewal, 'enrolled_at' => now(), 'due_on' => $dueOn,
            ]);
            $next->save();
            $this->audit->record(AuditAction::EnrollmentRenewed, $next, $company->id, after: ['course_id' => $enrollment->course_id, 'due_on' => $dueOn]);
            $courses[] = ['course' => $enrollment->course->title, 'due' => $dueOn];
        }

        $enrollments->first()->member->user->notify(new TrainingToRepeat($company->id, $company->name, $courses));
    }

    /** @return list<int> enrollments in courses that the practice does not want to give by itself */
    private function leftOut(Company $company): array
    {
        $rules = CourseAssignmentRule::query()->inEffect()->where('company_id', $company->id)->where('effect', RuleEffect::Exclude)->get();

        return $rules->flatMap(fn (CourseAssignmentRule $rule) => Enrollment::query()->where('company_id', $company->id)->where('course_id', $rule->course_id)->whereNotNull('expires_on')
            ->when($rule->training_role_id !== null, fn ($query) => $query->whereRelation('member', 'training_role_id', $rule->training_role_id))->pluck('id'))->unique()->values()->all();
    }
}
