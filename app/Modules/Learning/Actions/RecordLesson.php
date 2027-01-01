<?php

namespace App\Modules\Learning\Actions;

use App\Models\User;
use App\Modules\Badges\Services\NewAchievements;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Services\OpenCourse;
use Illuminate\Validation\ValidationException;

/** Notes that a learner opened or finished a lesson of their own course. */
class RecordLesson
{
    public function __construct(private readonly OpenCourse $course, private readonly FinishCourse $finish, private readonly NewAchievements $achievements) {}

    /** @throws ValidationException */
    public function open(User $user, Company $company, int $enrollmentId, int $lessonId): void
    {
        $this->course->change($user, $company, $enrollmentId, fn (Enrollment $enrollment) => $this->save($enrollment, $this->course->lesson($enrollment, $lessonId), false));
    }

    /**
     * @return bool whether this finished the course
     *
     * @throws ValidationException
     */
    public function complete(User $user, Company $company, int $enrollmentId, int $lessonId): bool
    {
        return $this->course->change($user, $company, $enrollmentId, function (Enrollment $enrollment) use ($user, $lessonId): bool {
            $lesson = $this->course->lesson($enrollment, $lessonId);

            if (! $lesson->type->isFinishedByLearner()) {
                throw ValidationException::withMessages(['lesson' => match ($lesson->type) {
                    LessonType::Quiz => 'Pass the quiz to finish this lesson.',
                    LessonType::Session => 'This lesson is finished once your trainer has noted that you came.',
                    default => 'This lesson is finished once you have reached its end.',
                }]);
            }

            $this->save($enrollment, $lesson, true);

            return $this->finish->whenComplete($enrollment, $user);
        });
    }

    /** @param  Enrollment  $enrollment  locked */
    public function save(Enrollment $enrollment, Lesson $lesson, bool $isDone): void
    {
        $progress = LessonProgress::query()->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson->id)->first()
            ?? (new LessonProgress)->forceFill(['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id, 'course_id' => $enrollment->course_id, 'opened_at' => now(), 'completed_at' => null]);

        // The first time counts.
        if ($isDone && $progress->completed_at === null) {
            $this->achievements->watch($enrollment->member->user);
            $progress->completed_at = now();
        }

        if ($progress->isDirty()) {
            $progress->save();
        }
    }
}
