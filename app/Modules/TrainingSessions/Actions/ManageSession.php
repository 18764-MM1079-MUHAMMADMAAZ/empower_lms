<?php

namespace App\Modules\TrainingSessions\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Enums\SessionNews;
use App\Modules\TrainingSessions\Models\SessionBooking;
use App\Modules\TrainingSessions\Models\TrainingSession;
use App\Modules\TrainingSessions\Notifications\SessionNotice;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Platform admins hold sessions for every practice, a Practice Admin those of the own practice: the same people as for courses. */
class ManageSession
{
    public function __construct(private readonly CourseAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @param  TrainingSession|null  $session  null for a new one
     * @param  int|null  $companyId  null for a session of Empower
     * @param  array<string, mixed>  $input  lesson, day, from, until (in US Eastern time), place, link, trainer and seats
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function save(?TrainingSession $session, ?int $companyId, array $input, User $by): TrainingSession
    {
        $this->access->authorize($by, $companyId, PlatformPermission::Sessions);
        $input = array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : $value, $input);
        $data = Validator::make($input, [
            'lesson' => ['required', 'integer'],
            'day' => ['required', 'date_format:Y-m-d'],
            'from' => ['required', 'date_format:H:i'],
            'until' => ['required', 'date_format:H:i', 'after:from'],
            'place' => ['required_without:link', 'nullable', 'string', 'max:255'],
            'link' => ['nullable', 'string', 'max:500', 'url:https'],
            'trainer' => ['nullable', 'string', 'max:255'],
            'seats' => ['nullable', 'integer', 'between:1,1000'],
        ], ['lesson.required' => 'Choose the lesson.', 'until.after' => 'The end must be later than the start.', 'place.required_without' => 'Enter a place, a link to join, or both.', 'link.url' => 'Enter a full address that starts with https://.'],
            ['from' => 'start', 'until' => 'end'])->validate();
        $times = [CarbonImmutable::parse("{$data['day']} {$data['from']}", LocalTime::zone())->utc(), CarbonImmutable::parse("{$data['day']} {$data['until']}", LocalTime::zone())->utc()];

        if ($times[0] <= now()) {
            throw ValidationException::withMessages(['day' => 'Choose a time that is still to come.']);
        }

        return DB::transaction(function () use ($session, $companyId, $data, $times, $by): TrainingSession {
            $isNew = $session === null;
            $session = $isNew ? (new TrainingSession)->forceFill(['company_id' => $companyId, 'created_by' => $by->id]) : $this->locked($session, $by);

            if (! $isNew) {
                $this->mustBeOpen($session);
            }

            // Who has a place has it for this lesson, so it cannot become another one.
            $lesson = $isNew ? $this->lessons($companyId)->find($data['lesson']) ?? throw ValidationException::withMessages(['lesson' => 'Choose a lesson from the list.']) : $session->lesson()->firstOrFail();
            $taken = $isNew ? 0 : $session->bookings()->count();

            if ($data['seats'] !== null && $data['seats'] < $taken) {
                throw ValidationException::withMessages(['seats' => "{$taken} people have a place already."]);
            }

            $session->forceFill([
                'lesson_id' => $lesson->id, 'course_id' => $lesson->course_id, 'starts_at' => $times[0], 'ends_at' => $times[1],
                'place' => $data['place'], 'join_url' => $data['link'], 'trainer' => $data['trainer'], 'seats' => $data['seats'],
            ]);
            $concernsPeople = ! $isNew && $session->isDirty(['starts_at', 'ends_at', 'place', 'join_url']);

            if ($session->isDirty('starts_at') && ! $isNew) {
                $session->bookings()->update(['reminded_at' => null]);
            }

            $session->save();
            $this->audit->record($isNew ? AuditAction::SessionCreated : AuditAction::SessionChanged, $session, $session->company_id, $by, after: ['lesson' => $lesson->title, 'starts_at' => $session->starts_at->toIso8601String(), 'place' => $session->place]);

            if ($concernsPeople) {
                $this->tell($session, SessionNews::Changed);
            }

            return $session;
        });
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function cancel(TrainingSession $session, User $by): void
    {
        DB::transaction(function () use ($session, $by): void {
            $session = $this->locked($session, $by);
            $this->mustBeOpen($session);
            $session->forceFill(['cancelled_at' => now()])->save();
            $this->audit->record(AuditAction::SessionCancelled, $session, $session->company_id, $by);
            $this->tell($session, SessionNews::Cancelled);
        });
    }

    /** @return Builder<Lesson> the lessons that sessions can be held for */
    public function lessons(?int $companyId): Builder
    {
        return Lesson::query()->where('type', LessonType::Session)->whereIn('course_id', $companyId === null
            ? Course::query()->whereNull('owner_company_id')->where('status', '!=', CourseStatus::Archived)->select('id')
            : Course::query()->where(fn (Builder $either) => $either->where(fn (Builder $own) => $own->where('owner_company_id', $companyId)->where('status', '!=', CourseStatus::Archived))
                ->orWhereIn('id', Course::query()->availableTo(Company::query()->findOrFail($companyId))->select('courses.id')))->select('id'));
    }

    private function tell(TrainingSession $session, SessionNews $news): void
    {
        $session->bookings()->with(['session.lesson', 'enrollment.member.user'])->where('state', BookingState::Booked)->get()
            ->each(fn (SessionBooking $booking) => $booking->enrollment->member->user->notify(SessionNotice::about($news, $booking)));
    }

    /** @throws ValidationException */
    private function mustBeOpen(TrainingSession $session): void
    {
        if ($session->cancelled_at !== null || $session->hasStarted()) {
            throw ValidationException::withMessages(['session' => $session->cancelled_at !== null ? 'This session is cancelled.' : 'This session has begun, so it can no longer be changed.']);
        }
    }

    /** @throws AuthorizationException */
    private function locked(TrainingSession $session, User $by): TrainingSession
    {
        $session = TrainingSession::query()->lockForUpdate()->findOrFail($session->id);
        $this->access->authorize($by, $session->company_id, PlatformPermission::Sessions);

        return $session;
    }
}
