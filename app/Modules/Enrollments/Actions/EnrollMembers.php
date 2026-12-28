<?php

namespace App\Modules\Enrollments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Models\EnrollmentBatch;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A manager enrolls people in courses. All of it happens or nothing, with one email per person. */
class EnrollMembers
{
    public function __construct(private readonly CompanyAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @param  list<int>  $memberIds
     * @param  list<int>  $courseIds
     * @param  bool  $repeat  whether people who finished a course take it again, as a new cycle
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Company $company, array $memberIds, array $courseIds, bool $repeat, User $by): EnrollmentBatch
    {
        return DB::transaction(function () use ($company, $memberIds, $courseIds, $repeat, $by): EnrollmentBatch {
            // One at a time per company, so that nobody is enrolled twice and the permission is current.
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);

            if (! $this->access->allows($by, $company->id, CompanyPermission::ManageEnrollments)) {
                throw new AuthorizationException('You cannot enroll people in this practice.');
            }

            if ($company->entitlements()->effective()->doesntExist()) {
                throw ValidationException::withMessages(['courses' => 'This practice has no active training package, so nobody could open the courses.']);
            }

            [$members, $courses] = [$this->members($company, $memberIds), $this->courses($company, $courseIds)];
            $earlier = Enrollment::query()->whereIn('company_member_id', $members->modelKeys())->whereIn('course_id', $courses->modelKeys())->get()
                ->groupBy(fn (Enrollment $enrollment): string => "{$enrollment->company_member_id}-{$enrollment->course_id}");
            $batch = (new EnrollmentBatch)->forceFill(['company_id' => $company->id, 'created_by' => $by->id, 'enrolled' => 0, 'already_enrolled' => 0, 'already_finished' => 0]);
            $batch->save();

            $rows = [];

            foreach ($members as $member) {
                $new = [];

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
                            'assignment_source' => AssignmentSource::Manual,
                            'assigned_by' => $by->id,
                            'enrollment_batch_id' => $batch->id,
                            'enrolled_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ])->getAttributes();
                        $batch->enrolled++;
                        $new[] = $course->title;
                    }
                }

                if ($new !== []) {
                    $member->user->notify(new EnrolledInCourses($company->name, $new));
                }
            }

            if ($batch->enrolled === 0) {
                throw ValidationException::withMessages(['people' => 'Everyone you chose already takes these courses or has finished them.']);
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                Enrollment::query()->insert($chunk);
            }

            $batch->save();
            $this->audit->record(AuditAction::MembersEnrolled, $batch, $company->id, $by, after: $batch->only(['enrolled', 'already_enrolled', 'already_finished']));

            return $batch;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, CompanyMember>
     *
     * @throws ValidationException
     */
    private function members(Company $company, array $ids): Collection
    {
        $members = $company->members()->with('user')->whereKey(array_unique($ids))->orderBy('id')->get();

        if ($members->isEmpty() || $members->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['people' => 'Choose people of this practice.']);
        }

        $suspended = $members->reject->isActive();

        if ($suspended->isNotEmpty()) {
            throw ValidationException::withMessages(['people' => 'Suspended people cannot be enrolled: '.$suspended->map(fn (CompanyMember $member): string => $member->user->name)->join(', ').'.']);
        }

        return $members;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Course>
     *
     * @throws ValidationException
     */
    private function courses(Company $company, array $ids): Collection
    {
        $courses = Course::query()->availableTo($company)->whereKey(array_unique($ids))->orderBy('title')->orderBy('id')->get();

        if ($courses->isEmpty() || $courses->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['courses' => 'Choose courses that your practice can use now.']);
        }

        return $courses;
    }
}
