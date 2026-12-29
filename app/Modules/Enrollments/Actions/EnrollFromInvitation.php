<?php

namespace App\Modules\Enrollments\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Models\EnrollmentBatch;

/**
 * Enrolls someone who just joined in the courses their invitation named. The invitation told them
 * already, so there is no second email. Courses that were withdrawn meanwhile are left out.
 */
class EnrollFromInvitation
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(CompanyMember $member, Invitation $invitation): void
    {
        $courses = $invitation->courses()->availableTo($invitation->company)->get();

        if ($courses->isEmpty()) {
            return;
        }

        $creators = EnrollmentBatch::query()->whereKey($courses->pluck('pivot.enrollment_batch_id')->unique())->pluck('created_by', 'id');

        foreach ($courses as $course) {
            (new Enrollment)->forceFill([
                'company_id' => $member->company_id,
                'company_member_id' => $member->id,
                'course_id' => $course->id,
                'status' => EnrollmentStatus::Active,
                'cycle' => 1,
                'assignment_source' => AssignmentSource::BulkUpload,
                'assigned_by' => $creators[$course->pivot->enrollment_batch_id],
                'enrollment_batch_id' => $course->pivot->enrollment_batch_id,
                'enrolled_at' => now(),
                'due_on' => $course->dueOn(),
            ])->save();
        }

        $this->audit->record(AuditAction::InvitationCoursesAdded, $member, $member->company_id, $member->user, after: ['courses' => $courses->modelKeys(), 'invitation_id' => $invitation->id]);
    }
}
