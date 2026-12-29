<?php

namespace App\Modules\Enrollments\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Models\EnrollmentBatch;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/** The part that enrolling by hand and by upload share. The caller locks the company, authorizes and opens the transaction. */
class BatchEnroller
{
    public function start(Company $company, AssignmentSource $source, User $by): EnrollmentBatch
    {
        $batch = (new EnrollmentBatch)->forceFill([
            'company_id' => $company->id, 'created_by' => $by->id, 'source' => $source,
            'enrolled' => 0, 'already_enrolled' => 0, 'already_finished' => 0, 'invited' => 0,
        ]);
        $batch->save();

        return $batch;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Course>
     *
     * @throws ValidationException
     */
    public function courses(Company $company, array $ids): Collection
    {
        if ($company->entitlements()->effective()->doesntExist()) {
            throw ValidationException::withMessages(['courses' => 'This practice has no active training package, so nobody could open the courses.']);
        }

        $courses = Course::query()->availableTo($company)->whereKey(array_unique($ids))->orderBy('title')->orderBy('id')->get();

        if ($courses->isEmpty() || $courses->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['courses' => 'Choose courses that your practice can use now.']);
        }

        return $courses;
    }

    /**
     * Adds the enrollments and their counts to the batch, with one email per person.
     *
     * @param  Collection<int, CompanyMember>  $members  active, with their users
     * @param  Collection<int, Course>  $courses
     * @param  string|null  $dueOn  a day for all of them; null for the days that each course gives
     */
    public function enroll(EnrollmentBatch $batch, Company $company, Collection $members, Collection $courses, bool $repeat, ?string $dueOn = null): void
    {
        $earlier = Enrollment::query()->whereIn('company_member_id', $members->modelKeys())->whereIn('course_id', $courses->modelKeys())->get()
            ->groupBy(fn (Enrollment $enrollment): string => "{$enrollment->company_member_id}-{$enrollment->course_id}");
        $rows = [];

        foreach ($members as $member) {
            [$new, $dates] = [[], []];

            foreach ($courses as $course) {
                $history = $earlier->get("{$member->id}-{$course->id}") ?? new Collection;

                if ($history->contains(fn (Enrollment $enrollment): bool => $enrollment->status->isOpen())) {
                    $batch->already_enrolled++;
                } elseif (! $repeat && $history->contains('status', EnrollmentStatus::Completed)) {
                    $batch->already_finished++;
                } else {
                    $rows[] = (new Enrollment)->forceFill([
                        'company_id' => $company->id,
                        'company_member_id' => $member->id,
                        'course_id' => $course->id,
                        'status' => EnrollmentStatus::Active,
                        'cycle' => (int) $history->max('cycle') + 1,
                        'assignment_source' => $batch->source,
                        'assigned_by' => $batch->created_by,
                        'enrollment_batch_id' => $batch->id,
                        'enrolled_at' => now(),
                        'due_on' => $due = $dueOn ?? $course->dueOn(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])->getAttributes();
                    $batch->enrolled++;
                    $new[] = $course->title;
                    $dates[$course->title] = $due;
                }
            }

            if ($new !== []) {
                $member->user->notify(new EnrolledInCourses($company->id, $company->name, $new, array_filter($dates)));
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Enrollment::query()->insert($chunk);
        }

        $batch->save();
    }
}
