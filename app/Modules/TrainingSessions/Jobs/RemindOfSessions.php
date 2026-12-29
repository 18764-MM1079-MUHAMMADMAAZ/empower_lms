<?php

namespace App\Modules\TrainingSessions\Jobs;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Enums\SessionNews;
use App\Modules\TrainingSessions\Models\SessionBooking;
use App\Modules\TrainingSessions\Models\TrainingSession;
use App\Modules\TrainingSessions\Notifications\SessionNotice;
use App\Support\LocalTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** The day before a session, for everyone who has a place in it. */
class RemindOfSessions implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function handle(): void
    {
        $tomorrow = LocalTime::now()->addDay()->toDateString();
        $sessions = TrainingSession::query()->upcoming()->where('starts_at', '>=', LocalTime::startOf($tomorrow))->where('starts_at', '<', LocalTime::endOf($tomorrow))->select('id');

        SessionBooking::query()->with(['session.lesson', 'enrollment.member.user'])->where('state', BookingState::Booked)->whereNull('reminded_at')->whereIn('training_session_id', $sessions)
            ->whereHas('enrollment', fn (Builder $enrollment) => $enrollment->whereRelation('member', 'membership_status', MembershipStatus::Active)->whereRelation('company', 'status', CompanyStatus::Active))
            ->eachById(function (SessionBooking $booking): void {
                DB::transaction(function () use ($booking): void {
                    // Whoever changes the row sends the reminder, so that a second run sends nothing.
                    if (SessionBooking::query()->whereKey($booking->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 1) {
                        $booking->enrollment->member->user->notify(SessionNotice::about(SessionNews::Tomorrow, $booking));
                    }
                });
            }, 200);
    }
}
