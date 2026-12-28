<?php

namespace App\Modules\Learning\Jobs;

use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Actions\FinishCourse;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Services\CourseProgress;
use App\Modules\Learning\Services\OpenCourse;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Finishes people who have done everything that a course needs now, because a lesson was removed or
 * became optional. It runs after such a change and once a day for courses that were closed meanwhile.
 */
class FinishDoneCourses implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    public int $timeout = 180;

    public int $uniqueFor = 3600;

    /** @param  int|null  $courseId  null for all courses */
    public function __construct(public readonly ?int $courseId = null)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->courseId;
    }

    public function handle(CourseProgress $progress, OpenCourse $course, FinishCourse $finish): void
    {
        Enrollment::query()->where('status', EnrollmentStatus::Active)
            ->when($this->courseId !== null, fn ($query) => $query->where('course_id', $this->courseId))
            ->whereIn('id', LessonProgress::query()->select('enrollment_id')->whereNotNull('completed_at'))
            ->with(['company', 'member.user'])
            ->chunkById(500, function (Collection $enrollments) use ($progress, $course, $finish): void {
                $done = array_filter($progress->for($enrollments), fn ($entry): bool => $entry->isComplete());

                foreach ($enrollments->whereIn('id', array_keys($done)) as $enrollment) {
                    try {
                        // Checks again, with the enrollment locked and only if the course is open to this person.
                        $course->change($enrollment->member->user, $enrollment->company, $enrollment->id, fn (Enrollment $locked): bool => $finish->whenComplete($locked, by: null));
                    } catch (ValidationException) {
                        // Closed to them now. The daily run tries again.
                    }
                }
            });
    }
}
