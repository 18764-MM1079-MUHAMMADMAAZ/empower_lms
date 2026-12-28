<?php

namespace App\Modules\Learning\Services;

use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Data\CourseOutline;
use App\Modules\Learning\Data\Progress;
use App\Modules\Learning\Models\LessonProgress;
use Illuminate\Support\Collection;

/** Progress is always counted from the lessons as they are now, so it stays right when a course changes. */
class CourseProgress
{
    /** For one course that the caller may show. */
    public function outline(Enrollment $enrollment): CourseOutline
    {
        return new CourseOutline(
            $enrollment,
            $enrollment->course->sections()->with('lessons.file')->get(),
            LessonProgress::query()->where('enrollment_id', $enrollment->id)->get()->keyBy('lesson_id'),
        );
    }

    /**
     * For a list, with two queries however long it is.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<int, Progress> by enrollment ID
     */
    public function for(Collection $enrollments): array
    {
        $courses = Lesson::query()->whereIn('course_id', $enrollments->pluck('course_id')->unique())
            ->groupBy('course_id')->selectRaw('course_id, sum(is_required) as required, count(*) as lessons')->toBase()->get()->keyBy('course_id');
        $done = Lesson::query()->join('lesson_progress', 'lesson_progress.lesson_id', '=', 'lessons.id')
            ->whereIn('lesson_progress.enrollment_id', $enrollments->pluck('id'))->whereNotNull('lesson_progress.completed_at')
            ->groupBy('lesson_progress.enrollment_id')->selectRaw('enrollment_id, sum(is_required) as required, count(*) as lessons')->toBase()->get()->keyBy('enrollment_id');
        $counts = fn (?object $row): array => ['required' => (int) $row?->required, 'lessons' => (int) $row?->lessons];

        return $enrollments->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->id => Progress::of(
            $counts($courses->get($enrollment->course_id)), $counts($done->get($enrollment->id)), $enrollment->status === EnrollmentStatus::Completed,
        )])->all();
    }
}
