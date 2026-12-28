<?php

namespace App\Modules\Enrollments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Pauses, resumes or withdraws an enrollment. The record itself always stays. */
class ChangeEnrollment
{
    public function __construct(private readonly CompanyAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Enrollment $enrollment, EnrollmentStatus $status, User $by): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $status, $by): Enrollment {
            Company::query()->lockForUpdate()->findOrFail($enrollment->company_id);
            $enrollment = Enrollment::query()->with('member')->lockForUpdate()->findOrFail($enrollment->id);

            if (! $this->access->allows($by, $enrollment->company_id, CompanyPermission::ManageEnrollments)) {
                throw new AuthorizationException('You cannot change this enrollment.');
            }

            // Withdrawing and enrolling again would give back used quiz attempts.
            if ($status === EnrollmentStatus::Withdrawn && $enrollment->member->user_id === $by->id) {
                throw new AuthorizationException('You cannot withdraw yourself from a course.');
            }

            if (! $enrollment->status->canBecome($status)) {
                throw ValidationException::withMessages(['enrollment' => "This enrollment is already {$enrollment->status->label()}. Reload the page to see where it stands."]);
            }

            $before = $enrollment->status;
            $enrollment->forceFill([
                'status' => $status,
                'suspended_at' => $status === EnrollmentStatus::Suspended ? now() : null,
                'withdrawn_at' => $status === EnrollmentStatus::Withdrawn ? now() : null,
            ])->save();
            $this->audit->record(AuditAction::EnrollmentStatusChanged, $enrollment, $enrollment->company_id, $by, ['status' => $before->value], ['status' => $status->value]);

            return $enrollment;
        });
    }
}
