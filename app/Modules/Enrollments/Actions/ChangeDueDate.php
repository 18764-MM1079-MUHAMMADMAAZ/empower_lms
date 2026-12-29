<?php

namespace App\Modules\Enrollments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Support\LocalTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gives someone more or less time for a course, or takes the due date away. Reminders begin again. */
class ChangeDueDate
{
    public function __construct(private readonly CompanyAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @param  string|null  $dueOn  a day such as 2026-12-29; null for no due date
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Enrollment $enrollment, ?string $dueOn, User $by): void
    {
        DB::transaction(function () use ($enrollment, $dueOn, $by): void {
            Company::query()->lockForUpdate()->findOrFail($enrollment->company_id);
            $enrollment = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);

            if (! $this->access->allows($by, $enrollment->company_id, CompanyPermission::ManageEnrollments)) {
                throw new AuthorizationException('You cannot change this enrollment.');
            }

            if (! $enrollment->status->isOpen()) {
                throw ValidationException::withMessages(['dueOn' => 'This course is no longer open for this person.']);
            }

            $before = $enrollment->due_on?->toDateString();

            if ($before === $dueOn) {
                return;
            }

            if ($dueOn !== null && $dueOn < LocalTime::today()) {
                throw ValidationException::withMessages(['dueOn' => 'Choose today or a later day.']);
            }

            $enrollment->forceFill(['due_on' => $dueOn, 'reminder_stage' => 0])->save();
            $this->audit->record(AuditAction::EnrollmentDueDateChanged, $enrollment, $enrollment->company_id, $by, ['due_on' => $before], ['due_on' => $dueOn]);
        });
    }
}
