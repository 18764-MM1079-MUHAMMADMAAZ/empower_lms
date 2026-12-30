<?php

namespace App\Modules\Courses\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Says which course has to be finished first. A global course can only require global courses; a
 * practice's course can also require its own. Loops are refused: nobody could start any of them.
 */
class ChangePrerequisites
{
    public function __construct(private readonly CourseAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function add(Course $course, Course $required, User $by): void
    {
        DB::transaction(function () use ($course, $required, $by): void {
            $siblings = $this->lockSiblings($course);
            $this->access->authorize($by, $course->owner_company_id, PlatformPermission::Courses);

            if ($required->owner_company_id !== null && $required->owner_company_id !== $course->owner_company_id) {
                throw new AuthorizationException('This course belongs to another practice.');
            }

            if ($this->needs($required->id, $course->id, $siblings)) {
                throw ValidationException::withMessages(['required' => "“{$required->title}” already needs this course, directly or through other courses."]);
            }

            if ($course->prerequisites()->syncWithoutDetaching([$required->id])['attached'] !== []) {
                $this->audit->record(AuditAction::CoursePrerequisiteAdded, $course, $course->owner_company_id, $by, after: ['required_course_id' => $required->id]);
            }
        });
    }

    /** @throws AuthorizationException */
    public function remove(Course $course, int $requiredCourseId, User $by): void
    {
        DB::transaction(function () use ($course, $requiredCourseId, $by): void {
            $this->lockSiblings($course);
            $this->access->authorize($by, $course->owner_company_id, PlatformPermission::Courses);

            if ($course->prerequisites()->detach($requiredCourseId) > 0) {
                $this->audit->record(AuditAction::CoursePrerequisiteRemoved, $course, $course->owner_company_id, $by, before: ['required_course_id' => $requiredCourseId]);
            }
        });
    }

    /**
     * A loop can only run through courses of one owner, because global courses never require a
     * practice's course. Locking them all keeps two changes from closing a loop together.
     *
     * @return list<int>
     */
    private function lockSiblings(Course $course): array
    {
        return Course::query()->where('owner_company_id', $course->owner_company_id)->orderBy('id')->lockForUpdate()->pluck('id')->all();
    }

    /** @param  list<int>  $siblings */
    private function needs(int $courseId, int $searchedId, array $siblings): bool
    {
        $links = DB::table('course_prerequisites')->whereIn('course_id', $siblings)->get()->groupBy('course_id');
        $open = [$courseId];
        $seen = [];

        while ($open !== []) {
            $current = array_pop($open);

            if ($current === $searchedId) {
                return true;
            }

            if (! isset($seen[$current])) {
                $seen[$current] = true;
                array_push($open, ...($links->get($current)?->pluck('required_course_id')->all() ?? []));
            }
        }

        return false;
    }
}
