<?php

namespace App\Modules\Paths\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Paths\Models\PathMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which course of a path comes next. A course waits only for earlier ones that the person really has to take and can open. */
class PathOrder
{
    /** @return Collection<int, LearningPath> the published paths of a person, the one they were put on first at the beginning */
    public function of(User $user, Company $company): Collection
    {
        return PathMember::query()->with('path.courses')->where('company_id', $company->id)->whereRelation('member', 'user_id', $user->id)
            ->whereRelation('path', 'status', CourseStatus::Published)->orderBy('id')->get()->pluck('path');
    }

    /**
     * @param  list<int>  $finished  courses that the person has finished before
     * @return array<int, string> by course, the title of the one to finish first
     */
    public function waiting(User $user, Company $company, array $finished): array
    {
        $paths = $this->of($user, $company);

        if ($paths->isEmpty()) {
            return [];
        }

        $courses = $paths->flatMap->courses->pluck('id')->unique()->diff($finished);
        $open = Enrollment::query()->where('company_id', $company->id)->whereRelation('member', 'user_id', $user->id)
            ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Suspended])->whereIn('course_id', $courses)->pluck('course_id');
        $titles = Course::query()->availableTo($company)->whereKey($open)->pluck('title', 'id');
        // What each course needs. Paths add to it, but never against it: otherwise two paths, or a path and
        // a required course, could wait for each other for ever.
        $needs = DB::table('course_prerequisites')->get()->groupBy('course_id')->map(fn (Collection $rows): array => $rows->pluck('required_course_id')->all())->all();
        $waiting = [];

        foreach ($paths as $path) {
            $earlier = [];

            foreach ($path->courses->whereIn('id', $titles->keys()) as $course) {
                foreach ($earlier as $first) {
                    if (! $this->reaches($needs, $first, $course->id)) {
                        $needs[$course->id][] = $first;
                        $waiting[$course->id] ??= $titles[$first];
                    }
                }

                $earlier[] = $course->id;
            }
        }

        return $waiting;
    }

    /** @param  array<int, list<int>>  $needs */
    private function reaches(array $needs, int $from, int $to): bool
    {
        [$open, $seen] = [[$from], []];

        while (($current = array_pop($open)) !== null) {
            if ($current === $to) {
                return true;
            }

            if (! isset($seen[$current])) {
                $seen[$current] = true;
                array_push($open, ...($needs[$current] ?? []));
            }
        }

        return false;
    }
}
