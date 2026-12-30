<?php

namespace App\Modules\TrainingSessions\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Services\OpenCourse;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Enums\SessionNews;
use App\Modules\TrainingSessions\Models\SessionBooking;
use App\Modules\TrainingSessions\Models\TrainingSession;
use App\Modules\TrainingSessions\Notifications\SessionNotice;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gives people a place in a session. Everyone has at most one place to come for each lesson: a new one replaces it. */
class BookSession
{
    public function __construct(private readonly OpenCourse $course, private readonly CourseAccess $access, private readonly AuditLogger $audit) {}

    /**
     * A learner takes a place.
     *
     * @throws ValidationException
     */
    public function join(User $user, Company $company, int $enrollmentId, int $sessionId): void
    {
        $this->course->change($user, $company, $enrollmentId, function (Enrollment $enrollment) use ($user, $company, $sessionId): void {
            $session = TrainingSession::query()->openTo($company->id)->where('course_id', $enrollment->course_id)->lockForUpdate()->findOrFail($sessionId);
            $this->course->lesson($enrollment, $session->lesson_id);

            if ($session->hasStarted()) {
                throw ValidationException::withMessages(['lesson' => 'This session has already begun. Choose another one.']);
            }

            $this->give($session, $enrollment, $user);
        });
    }

    /**
     * A learner gives the place back.
     *
     * @throws ValidationException
     */
    public function leave(User $user, Company $company, int $enrollmentId, int $sessionId): void
    {
        $this->course->change($user, $company, $enrollmentId, function (Enrollment $enrollment) use ($user, $sessionId): void {
            $session = TrainingSession::query()->lockForUpdate()->findOrFail($sessionId);

            if ($session->hasStarted()) {
                throw ValidationException::withMessages(['lesson' => 'This session has already begun.']);
            }

            $this->take($session->bookings()->where('enrollment_id', $enrollment->id)->where('state', BookingState::Booked)->firstOrFail(), $enrollment, $user);
        });
    }

    /**
     * An admin adds people, also after the start: some come without a place.
     *
     * @param  int|null  $companyId  the open practice; null when a platform admin adds people of any practice
     * @param  list<int>  $enrollmentIds
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function add(TrainingSession $session, ?int $companyId, array $enrollmentIds, User $by): void
    {
        DB::transaction(function () use ($session, $companyId, $enrollmentIds, $by): void {
            $this->access->authorize($by, $companyId, PlatformPermission::Sessions);
            $enrollments = $this->candidates($session, $companyId)->whereKey($enrollmentIds)->orderBy('id')->lockForUpdate()->get();
            $session = TrainingSession::query()->when($companyId !== null, fn (Builder $open) => $open->openTo($companyId))->lockForUpdate()->findOrFail($session->id);

            if ($enrollments->isEmpty() || $enrollments->count() !== count(array_unique($enrollmentIds))) {
                throw ValidationException::withMessages(['people' => 'Choose people from the list.']);
            }

            $enrollments->each(fn (Enrollment $enrollment) => $this->give($session, $enrollment, $by));
        });
    }

    /**
     * An admin takes someone off the list, before the session.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function remove(SessionBooking $booking, ?int $companyId, User $by): void
    {
        DB::transaction(function () use ($booking, $companyId, $by): void {
            $this->access->authorize($by, $companyId, PlatformPermission::Sessions);
            $enrollment = Enrollment::query()->when($companyId !== null, fn (Builder $own) => $own->where('company_id', $companyId))->lockForUpdate()->findOrFail($booking->enrollment_id);
            $booking = SessionBooking::query()->with('session')->lockForUpdate()->findOrFail($booking->id);

            if ($booking->state !== BookingState::Booked || $booking->session->hasStarted()) {
                throw ValidationException::withMessages(['people' => 'The session has begun. Note who came instead.']);
            }

            $this->take($booking, $enrollment, $by);
        });
    }

    /** @return Builder<Enrollment> people who still need this lesson and have no place in the session */
    public function candidates(TrainingSession $session, ?int $companyId): Builder
    {
        // Someone of another practice has no business in a practice's own session.
        $companyId = $session->company_id ?? $companyId;

        return Enrollment::query()->where('enrollments.course_id', $session->course_id)->whereIn('enrollments.status', [EnrollmentStatus::Active, EnrollmentStatus::Suspended])
            ->when($companyId !== null, fn (Builder $own) => $own->where('enrollments.company_id', $companyId))
            ->whereNotIn('enrollments.id', SessionBooking::query()->where('training_session_id', $session->id)->select('enrollment_id'))
            ->whereNotIn('enrollments.id', LessonProgress::query()->where('lesson_id', $session->lesson_id)->whereNotNull('completed_at')->select('enrollment_id'));
    }

    /**
     * @param  TrainingSession  $session  locked, so that no seat is given twice
     * @param  Enrollment  $enrollment  locked
     *
     * @throws ValidationException
     */
    private function give(TrainingSession $session, Enrollment $enrollment, User $by): void
    {
        [$field, $isDone] = [$by->id === $enrollment->member()->value('user_id') ? 'lesson' : 'people', LessonProgress::query()->where('lesson_id', $session->lesson_id)->where('enrollment_id', $enrollment->id)->whereNotNull('completed_at')->exists()];
        $refusal = match (true) {
            $session->cancelled_at !== null => 'This session is cancelled.',
            ! $enrollment->status->isOpen() || $isDone => 'This lesson is finished already.',
            $session->seats !== null && $session->bookings()->count() >= $session->seats => 'There are not enough free seats in this session.',
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages([$field => $refusal]);
        }

        if ($session->bookings()->where('enrollment_id', $enrollment->id)->exists()) {
            return;
        }

        SessionBooking::query()->where('enrollment_id', $enrollment->id)->where('state', BookingState::Booked)
            ->whereHas('session', fn (Builder $other) => $other->where('lesson_id', $session->lesson_id)->where('starts_at', '>', now()))->delete();
        $booking = (new SessionBooking)->forceFill(['training_session_id' => $session->id, 'enrollment_id' => $enrollment->id, 'state' => BookingState::Booked, 'booked_by' => $by->id, 'booked_at' => now(), 'reminded_at' => null]);
        $booking->save();
        $this->audit->record(AuditAction::SessionJoined, $session, $enrollment->company_id, $by, after: ['enrollment_id' => $enrollment->id]);

        if (! $session->hasStarted()) {
            $booking->load(['session.lesson', 'enrollment.member.user']);
            $booking->enrollment->member->user->notify(SessionNotice::about(SessionNews::Booked, $booking));
        }
    }

    private function take(SessionBooking $booking, Enrollment $enrollment, User $by): void
    {
        $booking->delete();
        $this->audit->record(AuditAction::SessionLeft, $booking, $enrollment->company_id, $by, before: $booking->only(['training_session_id', 'enrollment_id']));
    }
}
