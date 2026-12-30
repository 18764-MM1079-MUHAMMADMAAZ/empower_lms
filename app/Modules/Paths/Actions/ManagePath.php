<?php

namespace App\Modules\Paths\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Roles\Enums\PlatformPermission;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Platform admins keep the paths of Empower, a Practice Admin those of the own practice: the same people as for courses. */
class ManagePath
{
    public const int FEWEST_COURSES = 2;

    public const int MOST_COURSES = 50;

    public function __construct(private readonly CourseAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @param  int|null  $companyId  null for a path of Empower
     *
     * @throws AuthorizationException
     */
    public function create(?int $companyId, string $title, User $by): LearningPath
    {
        $this->access->authorize($by, $companyId, PlatformPermission::Paths);

        return DB::transaction(function () use ($companyId, $title, $by): LearningPath {
            $path = (new LearningPath)->forceFill(['owner_company_id' => $companyId, 'title' => trim($title)]);
            $path->save();
            $this->audit->record(AuditAction::PathCreated, $path, $companyId, $by, after: ['title' => $path->title]);

            return $path;
        });
    }

    /** @throws AuthorizationException */
    public function update(LearningPath $path, string $title, ?string $description, User $by): void
    {
        $this->change($path, $by, function (LearningPath $path) use ($title, $description): array {
            $before = $path->only(['title', 'description']);
            $path->forceFill(['title' => trim($title), 'description' => trim((string) $description) ?: null])->save();

            return [$before, $path->only(['title', 'description'])];
        });
    }

    /**
     * Adds a course at the end. People who are on the path already do not get it by themselves.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function addCourse(LearningPath $path, int $courseId, User $by): void
    {
        $this->change($path, $by, function (LearningPath $path) use ($courseId): array {
            if ($path->courses()->count() >= self::MOST_COURSES) {
                throw ValidationException::withMessages(['course' => 'A path has at most '.self::MOST_COURSES.' courses.']);
            }

            if ($this->candidates($path)->whereKey($courseId)->doesntExist()) {
                throw ValidationException::withMessages(['course' => 'Choose a course from the list.']);
            }

            $before = $this->order($path);
            $path->courses()->attach($courseId, ['position' => (int) DB::table('learning_path_courses')->where('learning_path_id', $path->id)->max('position') + 1]);

            return [['courses' => $before], ['courses' => $this->order($path)]];
        });
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function removeCourse(LearningPath $path, int $courseId, User $by): void
    {
        $this->change($path, $by, function (LearningPath $path) use ($courseId): array {
            $before = $this->order($path);

            if ($path->status === CourseStatus::Published && count($before) <= self::FEWEST_COURSES) {
                throw ValidationException::withMessages(['course' => 'A published path needs at least '.self::FEWEST_COURSES.' courses. Add another one first, or archive the path.']);
            }

            $path->courses()->detach($courseId);

            return [['courses' => $before], ['courses' => $this->order($path)]];
        });
    }

    /**
     * Changes places with the course before it. The first one stays where it is.
     *
     * @throws AuthorizationException
     */
    public function moveUp(LearningPath $path, int $courseId, User $by): void
    {
        $this->change($path, $by, function (LearningPath $path) use ($courseId): array {
            $before = $order = $this->order($path);
            $index = array_search($courseId, $order, true);

            if ($index !== false && $index > 0) {
                [$order[$index - 1], $order[$index]] = [$order[$index], $order[$index - 1]];

                foreach ($order as $position => $id) {
                    $path->courses()->updateExistingPivot($id, ['position' => $position + 1]);
                }
            }

            return [['courses' => $before], ['courses' => $order]];
        });
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function changeStatus(LearningPath $path, CourseStatus $status, User $by): void
    {
        $this->change($path, $by, function (LearningPath $path) use ($status): array {
            $before = $path->status;

            if ($before !== $status && ! $before->canBecome($status)) {
                throw ValidationException::withMessages(['status' => "A path that is {$before->value} cannot become {$status->value}."]);
            }

            if ($status === CourseStatus::Published && $path->courses()->count() < self::FEWEST_COURSES) {
                throw ValidationException::withMessages(['status' => 'Add at least '.self::FEWEST_COURSES.' courses before you publish this path.']);
            }

            $path->forceFill(['status' => $status])->save();

            return [['status' => $before->value], ['status' => $status->value]];
        });
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function delete(LearningPath $path, User $by): void
    {
        DB::transaction(function () use ($path, $by): void {
            $path = $this->locked($path, $by);

            if ($path->members()->exists()) {
                throw ValidationException::withMessages(['status' => 'People are on this path, so it can only be archived.']);
            }

            $path->delete();
            $this->audit->record(AuditAction::PathDeleted, $path, $path->owner_company_id, $by, before: ['title' => $path->title]);
        });
    }

    /** @return Builder<Course> courses that can still be added: also own drafts, which people get once they are published */
    public function candidates(LearningPath $path): Builder
    {
        return Course::query()->where('status', '!=', CourseStatus::Archived)
            ->where(fn (Builder $either) => $either->when($path->owner_company_id === null, fn (Builder $global) => $global->whereNull('owner_company_id'), fn (Builder $query) => $query
                ->where('owner_company_id', $path->owner_company_id)->orWhereIn('id', Course::query()->availableTo($path->owner()->firstOrFail())->select('courses.id'))))
            ->whereNotIn('id', DB::table('learning_path_courses')->where('learning_path_id', $path->id)->select('course_id'));
    }

    /** @param  Closure(LearningPath): array{array<string, mixed>, array<string, mixed>}  $change  gives what it was and what it is */
    private function change(LearningPath $path, User $by, Closure $change): void
    {
        DB::transaction(function () use ($path, $by, $change): void {
            $path = $this->locked($path, $by);
            [$before, $after] = $change($path);

            if ($before !== $after) {
                $this->audit->record(AuditAction::PathChanged, $path, $path->owner_company_id, $by, $before, $after);
            }
        });
    }

    /** @return list<int> */
    private function order(LearningPath $path): array
    {
        return $path->courses()->pluck('courses.id')->all();
    }

    /** @throws AuthorizationException */
    private function locked(LearningPath $path, User $by): LearningPath
    {
        $path = LearningPath::query()->lockForUpdate()->findOrFail($path->id);
        $this->access->authorize($by, $path->owner_company_id, PlatformPermission::Paths);

        return $path;
    }
}
