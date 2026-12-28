<?php

namespace App\Modules\Enrollments\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Services\AccessDecision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** "May this learner open this course now?" Every page and file of a course asks here each time. */
class CourseEntry
{
    public function __construct(private readonly AccessDecision $decision) {}

    /** @return Builder<Enrollment> the user's own enrollments in this company */
    public function enrollments(User $user, Company $company): Builder
    {
        return Enrollment::query()->where('company_id', $company->id)->whereRelation('member', 'user_id', $user->id);
    }

    public function canOpen(User $user, Company $company, Course $course): bool
    {
        $enrollments = $this->enrollments($user, $company)->where('course_id', $course->id)->get();

        return count($this->closed($user, $company, $enrollments)) < $enrollments->count();
    }

    /**
     * Why enrollments cannot be opened now, by enrollment ID. One that is missing here is open.
     *
     * @param  Collection<int, Enrollment>  $enrollments  the user's own, in this company
     * @return array<int, string>
     */
    public function closed(User $user, Company $company, Collection $enrollments): array
    {
        $access = $this->decision->for($user, $company);

        if (! $access->isAllowed()) {
            return $enrollments->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->id => $access->message()])->all();
        }

        $courses = Course::query()->availableTo($company)->whereKey($enrollments->pluck('course_id'))
            ->with(['prerequisites' => fn ($required) => $required->availableTo($company)->orderBy('title')])->get()->keyBy('id');
        $finished = $this->enrollments($user, $company)->where('status', EnrollmentStatus::Completed)->pluck('course_id')->all();

        return $enrollments->mapWithKeys(fn (Enrollment $enrollment): array => [
            $enrollment->id => $this->reason($enrollment, $courses->get($enrollment->course_id), $finished),
        ])->filter()->all();
    }

    /** @param  list<int>  $finished  course IDs */
    private function reason(Enrollment $enrollment, ?Course $course, array $finished): ?string
    {
        $missing = $course?->prerequisites->whereNotIn('id', $finished)->pluck('title') ?? collect();

        return match (true) {
            $enrollment->status === EnrollmentStatus::Withdrawn => 'You are no longer enrolled in this course.',
            $enrollment->status === EnrollmentStatus::Suspended => 'Your practice paused this course for you.',
            $course === null => 'This course is not available at the moment.',
            // Someone who finished the course may always look back.
            $enrollment->status === EnrollmentStatus::Active && $missing->isNotEmpty() => 'Finish first: '.$missing->join(', ').'.',
            default => null,
        };
    }
}
