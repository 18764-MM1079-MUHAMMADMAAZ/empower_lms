<?php

namespace App\Modules\Learning\Data;

use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use Illuminate\Support\Collection;

/** The lessons of a course in order, with what one enrollment has done of them. */
final readonly class CourseOutline
{
    /** @var Collection<int, Lesson> */
    public Collection $lessons;

    /**
     * @param  Collection<int, CourseSection>  $sections  with their lessons
     * @param  Collection<int, LessonProgress>  $progress  by lesson ID
     */
    public function __construct(public Enrollment $enrollment, public Collection $sections, private Collection $progress)
    {
        $this->lessons = $sections->flatMap(fn (CourseSection $section) => $section->lessons)->values();
    }

    public function lesson(int $lessonId): ?Lesson
    {
        return $this->lessons->firstWhere('id', $lessonId);
    }

    public function isDone(Lesson $lesson): bool
    {
        return $this->progress->get($lesson->id)?->completed_at !== null;
    }

    /** In a course with a fixed order: something needed before this lesson is not done yet. */
    public function isLocked(Lesson $lesson): bool
    {
        return $this->enrollment->course->lessons_in_order && $this->enrollment->status !== EnrollmentStatus::Completed && ! $this->isDone($lesson)
            && $this->lessons->take($this->position($lesson))->contains(fn (Lesson $earlier): bool => $earlier->is_required && ! $this->isDone($earlier));
    }

    public function isStarted(): bool
    {
        return $this->progress->isNotEmpty();
    }

    public function previous(Lesson $lesson): ?Lesson
    {
        return $this->lessons->get($this->position($lesson) - 1);
    }

    public function next(Lesson $lesson): ?Lesson
    {
        return $this->lessons->get($this->position($lesson) + 1);
    }

    /** Where to go on: the first lesson that is not done, or the first of all. */
    public function current(): ?Lesson
    {
        return $this->lessons->first(fn (Lesson $lesson): bool => ! $this->isDone($lesson)) ?? $this->lessons->first();
    }

    public function progress(): Progress
    {
        $done = $this->lessons->filter(fn (Lesson $lesson): bool => $this->isDone($lesson));

        return Progress::of(
            ['required' => $this->lessons->where('is_required', true)->count(), 'lessons' => $this->lessons->count()],
            ['required' => $done->where('is_required', true)->count(), 'lessons' => $done->count()],
            $this->enrollment->status === EnrollmentStatus::Completed,
        );
    }

    private function position(Lesson $lesson): int
    {
        return (int) $this->lessons->search(fn (Lesson $item): bool => $item->id === $lesson->id);
    }
}
