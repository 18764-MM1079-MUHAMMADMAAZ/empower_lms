<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Services\CourseEntry;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Runs a change to a learner's own work: with the enrollment locked, and only while the course is open to them. */
class OpenCourse
{
    public function __construct(private readonly CourseEntry $entry) {}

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
}
