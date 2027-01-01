<?php

namespace App\Modules\Courses\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Models\CompanyCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Integrations\Moodle\Enums\MoodleRecordKind;
use App\Modules\Integrations\Moodle\Models\MoodleRecord;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Scorm\Models\ScormPackage;
use App\Modules\Scorm\Services\PackageFiles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Deletes a global course that nobody was ever enrolled in, with its lessons, files and course rules.
 * One with training records can only be archived: the history of people is never deleted.
 */
class DeleteCourse
{
    public function __construct(private readonly CourseAccess $access, private readonly PackageFiles $packages, private readonly AuditLogger $audit) {}

    /** Why it cannot be deleted, or null when it can. */
    public function obstacle(Course $course): ?string
    {
        return match (true) {
            Enrollment::query()->where('course_id', $course->id)->exists() => 'People were enrolled in this course. Their training records stay, so it can only be archived.',
            DB::table('invitation_courses')->where('course_id', $course->id)->exists() => 'People were invited to this course, so it can only be archived.',
            DB::table('course_prerequisites')->where('required_course_id', $course->id)->exists() => 'Another course has to be finished after this one. Remove it there first.',
            DB::table('learning_path_courses')->where('course_id', $course->id)->exists() => 'This course is part of a learning path. Remove it there first.',
            DB::table('training_sessions')->where('course_id', $course->id)->exists() => 'Sessions were planned for this course, so it can only be archived.',
            default => null,
        };
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Course $course, User $by): void
    {
        [$paths, $folders] = DB::transaction(function () use ($course, $by): array {
            $course = Course::query()->lockForUpdate()->findOrFail($course->id);

            if (! $course->isGlobal()) {
                throw new InvalidArgumentException('Only global courses can be deleted.');
            }

            $this->access->authorize($by, null, PlatformPermission::Courses);
            $obstacle = $this->obstacle($course);

            if ($obstacle !== null) {
                throw ValidationException::withMessages(['delete' => $obstacle]);
            }

            // Also what was removed from the course earlier and is only marked.
            $lessons = Lesson::withTrashed()->where('course_id', $course->id)->pluck('id');
            $paths = LessonFile::query()->whereIn('lesson_id', $lessons)->pluck('path')->push(...array_values($course->imagePaths()))->all();

            $folders = ScormPackage::query()->whereIn('lesson_id', $lessons)->pluck('folder')->all();

            Quiz::query()->whereIn('lesson_id', $lessons)->delete();
            ScormPackage::query()->whereIn('lesson_id', $lessons)->delete();
            LessonFile::query()->whereIn('lesson_id', $lessons)->delete();
            Lesson::withTrashed()->where('course_id', $course->id)->forceDelete();
            CourseSection::withTrashed()->where('course_id', $course->id)->forceDelete();
            CourseAssignmentRule::query()->where('course_id', $course->id)->delete();
            CompanyCourse::query()->where('course_id', $course->id)->delete();
            $course->prerequisites()->detach();
            // Otherwise a later import would look for a course that is gone.
            MoodleRecord::query()->where('kind', MoodleRecordKind::Course)->where('record_id', $course->id)->delete();
            MoodleRecord::query()->where('kind', MoodleRecordKind::Lesson)->whereIn('record_id', $lessons)->delete();
            $course->delete();
            $this->audit->record(AuditAction::CourseDeleted, $course, actor: $by, before: ['title' => $course->title, 'status' => $course->status->value, 'lessons' => $lessons->count()]);

            return [$paths, $folders];
        });

        foreach ($paths as $path) {
            rescue(fn () => Storage::disk('lessons')->delete($path));
        }

        array_walk($folders, fn (string $folder) => $this->packages->delete($folder));
    }
}
