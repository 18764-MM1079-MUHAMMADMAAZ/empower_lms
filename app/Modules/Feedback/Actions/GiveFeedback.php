<?php

namespace App\Modules\Feedback\Actions;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Feedback\Models\CourseFeedback;
use App\Modules\Learning\Services\OpenCourse;
use App\Support\LocalTime;
use Illuminate\Validation\ValidationException;

/**
 * A learner says what they thought of a course they finished. It is not in the audit log on purpose:
 * people are told that their name is not shown.
 */
class GiveFeedback
{
    /** After that nobody remembers a course well. */
    private const int DAYS = 60;

    public function __construct(private readonly OpenCourse $course) {}

    /** @param  Enrollment  $enrollment  with its course */
    public function isAsked(Enrollment $enrollment): bool
    {
        return $enrollment->course->asks_feedback && $enrollment->status === EnrollmentStatus::Completed
            && $enrollment->completed_at?->isAfter(now()->subDays(self::DAYS)) === true
            && CourseFeedback::query()->where('enrollment_id', $enrollment->id)->doesntExist();
    }

    /**
     * @param  int  $usefulness  from 1 to 5
     * @param  int  $clarity  from 1 to 5
     *
     * @throws ValidationException
     */
    public function handle(User $user, Company $company, int $enrollmentId, int $usefulness, int $clarity, ?string $comment): void
    {
        $this->course->change($user, $company, $enrollmentId, function (Enrollment $enrollment) use ($usefulness, $clarity, $comment): void {
            if (! $this->isAsked($enrollment)) {
                throw ValidationException::withMessages(['lesson' => 'You cannot give feedback on this course now.']);
            }

            (new CourseFeedback)->forceFill([
                'enrollment_id' => $enrollment->id, 'course_id' => $enrollment->course_id, 'company_id' => $enrollment->company_id,
                'usefulness' => $usefulness, 'clarity' => $clarity, 'comment' => trim((string) $comment) ?: null, 'given_on' => LocalTime::today(),
            ])->save();
        });
    }
}
