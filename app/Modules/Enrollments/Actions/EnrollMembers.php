<?php

namespace App\Modules\Enrollments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Models\EnrollmentBatch;
use App\Modules\Enrollments\Services\BatchEnroller;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Support\LocalTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A manager enrolls people in courses. All of it happens or nothing, with one email per person. */
class EnrollMembers
{
    public function __construct(private readonly CompanyAccess $access, private readonly BatchEnroller $enroller, private readonly AuditLogger $audit) {}

    /**
     * @param  list<int>  $memberIds
     * @param  list<int>  $courseIds
     * @param  bool  $repeat  whether people who finished a course take it again, as a new cycle
     * @param  string|null  $dueOn  a day for all of them; null for the days that each course gives
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Company $company, array $memberIds, array $courseIds, bool $repeat, User $by, ?string $dueOn = null): EnrollmentBatch
    {
        return DB::transaction(function () use ($company, $memberIds, $courseIds, $repeat, $by, $dueOn): EnrollmentBatch {
            // One at a time per company, so that nobody is enrolled twice and the permission is current.
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);

            if (! $this->access->allows($by, $company->id, CompanyPermission::ManageEnrollments)) {
                throw new AuthorizationException('You cannot enroll people in this practice.');
            }

            if ($dueOn !== null && $dueOn < LocalTime::today()) {
                throw ValidationException::withMessages(['dueOn' => 'Choose today or a later day.']);
            }

            [$courses, $members] = [$this->enroller->courses($company, $courseIds), $this->members($company, $memberIds)];
            $batch = $this->enroller->start($company, AssignmentSource::Manual, $by);
            $this->enroller->enroll($batch, $company, $members, $courses, $repeat, $dueOn);

            if ($batch->enrolled === 0) {
                throw ValidationException::withMessages(['people' => 'Everyone you chose already takes these courses or has finished them.']);
            }

            $this->audit->record(AuditAction::MembersEnrolled, $batch, $company->id, $by, after: $batch->only(['enrolled', 'already_enrolled', 'already_finished']));

            return $batch;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, CompanyMember>
     *
     * @throws ValidationException
     */
    private function members(Company $company, array $ids): Collection
    {
        $members = $company->members()->with('user')->whereKey(array_unique($ids))->orderBy('id')->get();

        if ($members->isEmpty() || $members->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['people' => 'Choose people of this practice.']);
        }

        $suspended = $members->reject->isActive();

        if ($suspended->isNotEmpty()) {
            throw ValidationException::withMessages(['people' => 'Suspended people cannot be enrolled: '.$suspended->map(fn (CompanyMember $member): string => $member->user->name)->join(', ').'.']);
        }

        return $members;
    }
}
