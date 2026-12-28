<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Services\CourseEntry;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Runs a change to a learner's own work: with the enrollment locked, and only while the course is open to them. */
class OpenCourse
{
    public function __construct(private readonly CourseEntry $entry, private readonly CourseProgress $progress) {}

    /**
     * @template T
     *
     * @param  Closure(Enrollment): T  $change
     * @return T
     *
     * @throws ValidationException
     */
    public function change(User $user, Company $company, int $enrollmentId, Closure $change): mixed
    {
        return DB::transaction(function () use ($user, $company, $enrollmentId, $change): mixed {
            // Managers lock the company before an enrollment. The same order here avoids a deadlock,
            // and a shared lock lets colleagues work at the same time.
            Company::query()->sharedLock()->findOrFail($company->id);
            $enrollment = $this->entry->enrollments($user, $company)->with('course')->lockForUpdate()->findOrFail($enrollmentId);
            $closed = $this->entry->closed($user, $company, collect([$enrollment]))[$enrollment->id] ?? null;

            if ($closed !== null) {
                throw ValidationException::withMessages(['lesson' => $closed]);
            }

            return $change($enrollment);
        });
    }

    /**
     * A lesson of the course that the learner may work on now.
     *
     * @param  Enrollment  $enrollment  from change()
     *
     * @throws ValidationException
     */
    public function lesson(Enrollment $enrollment, int $lessonId): Lesson
    {
        $outline = $this->progress->outline($enrollment);
        $lesson = $outline->lesson($lessonId) ?? throw (new ModelNotFoundException)->setModel(Lesson::class, [$lessonId]);

        if ($outline->isLocked($lesson)) {
            throw ValidationException::withMessages(['lesson' => 'Finish the lessons before this one first.']);
        }

        return $lesson;
    }

    /** For files, which are asked for by lesson and not by enrollment. */
    public function mayOpen(User $user, Company $company, Lesson $lesson): bool
    {
        $enrollments = $this->entry->enrollments($user, $company)->with('course')->where('course_id', $lesson->course_id)->get();
        $closed = $this->entry->closed($user, $company, $enrollments);

        return $enrollments->reject(fn (Enrollment $enrollment): bool => isset($closed[$enrollment->id]))
            ->contains(fn (Enrollment $enrollment): bool => ! $enrollment->course->lessons_in_order || ! $this->progress->outline($enrollment)->isLocked($lesson));
    }
}
