<?php

namespace App\Modules\TrainingSessions\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Actions\FinishCourse;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Models\SessionBooking;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Notes who came. That finishes the lesson, and the course when nothing else is missing, so it cannot be taken back. */
class MarkAttendance
{
    public function __construct(private readonly CourseAccess $access, private readonly RecordLesson $lessons, private readonly FinishCourse $finish, private readonly AuditLogger $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(SessionBooking $booking, bool $hasCome, User $by): void
    {
        DB::transaction(function () use ($booking, $hasCome, $by): void {
            Company::query()->sharedLock()->findOrFail($booking->enrollment()->value('company_id'));
            $enrollment = Enrollment::query()->with(['course', 'member.user', 'company'])->lockForUpdate()->findOrFail($booking->enrollment_id);
            $booking = SessionBooking::query()->with('session.lesson')->lockForUpdate()->findOrFail($booking->id);
            $this->access->authorize($by, $booking->session->company_id, PlatformPermission::Sessions);

            if ($booking->session->cancelled_at !== null || ! $booking->session->hasStarted()) {
                throw ValidationException::withMessages(['people' => $booking->session->cancelled_at !== null ? 'This session is cancelled.' : 'You can note who came once the session has begun.']);
            }

            if ($booking->state === BookingState::Attended) {
                if ($hasCome) {
                    return;
                }

                throw ValidationException::withMessages(['people' => 'The lesson is finished for this person, so this can no longer be changed.']);
            }

            $before = $booking->state;
            $booking->forceFill(['state' => $hasCome ? BookingState::Attended : BookingState::Missed, 'marked_by' => $by->id, 'marked_at' => now()])->save();
            $this->audit->record(AuditAction::AttendanceNoted, $booking, $enrollment->company_id, $by, ['state' => $before->value], ['state' => $booking->state->value]);

            if ($hasCome && $enrollment->status !== EnrollmentStatus::Withdrawn && ! $booking->session->lesson->trashed()) {
                $this->lessons->save($enrollment, $booking->session->lesson, true);
                $this->finish->whenComplete($enrollment, $by);
            }
        });
    }
}
