<?php

namespace App\Modules\Enrollments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Actions\InviteMember;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Data\PlannedRow;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\UploadOutcome;
use App\Modules\Enrollments\Models\EnrollmentBatch;
use App\Modules\Enrollments\Services\BatchEnroller;
use App\Modules\Enrollments\Services\StaffFileReader;
use App\Modules\Enrollments\Services\UploadPlanner;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invites the new people of an uploaded list and enrolls the ones who are members already. All of it
 * happens or nothing, and each person gets one email. Doing it twice finds nothing left to do.
 */
class UploadStaff
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly UploadPlanner $planner,
        private readonly BatchEnroller $enroller,
        private readonly InviteMember $invite,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array{line: int, name: string, email: string, role: string}>  $rows
     * @param  list<int>  $courseIds  none: people are only invited, and the course rules decide
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Company $company, array $rows, array $courseIds, User $by): EnrollmentBatch
    {
        return DB::transaction(function () use ($company, $rows, $courseIds, $by): EnrollmentBatch {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);

            foreach ([CompanyPermission::ManageMembers, CompanyPermission::ManageEnrollments] as $permission) {
                if (! $this->access->allows($by, $company->id, $permission)) {
                    throw new AuthorizationException('You cannot add people to this practice.');
                }
            }

            if ($rows === [] || count($rows) > StaffFileReader::MAX_PEOPLE) {
                throw ValidationException::withMessages(['file' => 'Choose a file with 1 to '.StaffFileReader::MAX_PEOPLE.' people.']);
            }

            $courses = $courseIds === [] ? new Collection : $this->enroller->courses($company, $courseIds);
            $plan = collect($this->planner->plan($company, $rows, $courses))->groupBy(fn (PlannedRow $row): string => $row->outcome->value);

            if ($plan->has(UploadOutcome::Error->value)) {
                throw ValidationException::withMessages(['file' => 'Some rows need fixing. Nothing was saved.']);
            }

            if ($plan->keys()->all() === [UploadOutcome::Nothing->value]) {
                throw ValidationException::withMessages(['file' => 'Everyone in this file is already invited or enrolled. There is nothing to do.']);
            }

            $batch = $this->enroller->start($company, AssignmentSource::BulkUpload, $by);

            if ($plan->has(UploadOutcome::Enroll->value)) {
                $this->enroller->enroll($batch, $company, new Collection($plan[UploadOutcome::Enroll->value]->pluck('member')->all()), $courses, repeat: false);
            }

            $this->sendInvitations($company, $plan->get(UploadOutcome::Invite->value, collect())->concat($plan->get(UploadOutcome::InviteAgain->value, collect())), $courses, $batch, $by);
            $batch->save();
            $this->audit->record(AuditAction::MembersEnrolled, $batch, $company->id, $by, after: ['source' => $batch->source->value, 'rows' => count($rows)] + $batch->only(['invited', 'enrolled', 'already_enrolled', 'already_finished']));

            return $batch;
        });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PlannedRow>  $rows
     * @param  Collection<int, Course>  $courses
     */
    private function sendInvitations(Company $company, \Illuminate\Support\Collection $rows, Collection $courses, EnrollmentBatch $batch, User $by): void
    {
        foreach ($rows as $row) {
            $row->invitation === null
                ? $this->invite->handle($company, $row->name, $row->email, $row->role, $by, $courses->modelKeys(), $batch->id)
                : $this->invite->addCourses($row->invitation, $courses->modelKeys(), $batch->id, $by);
            $batch->invited++;
        }
    }
}
