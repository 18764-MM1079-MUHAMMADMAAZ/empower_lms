<?php

namespace App\Modules\Paths\Services;

use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Data\Progress;
use App\Modules\Paths\Models\LearningPath;

/** How many courses of a path people have finished, of those they were enrolled in. */
class PathProgress
{
    /**
     * @param  list<int>  $memberIds
     * @return array<int, Progress> by member; without an entry nobody of them has a course of the path
     */
    public function for(LearningPath $path, array $memberIds): array
    {
        return Enrollment::query()->whereIn('company_member_id', $memberIds)->whereIn('course_id', $path->courses()->select('courses.id'))->where('status', '!=', EnrollmentStatus::Withdrawn)
            ->groupBy('company_member_id')->selectRaw("company_member_id, count(distinct course_id) as total, count(distinct if(status = 'completed', course_id, null)) as done")->toBase()->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->company_member_id => new Progress((int) $row->done, (int) $row->total)])->all();
    }
}
