<?php

namespace App\Modules\Enrollments\Actions;

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\TrainingReminder;
use App\Modules\Enrollments\Services\ReminderStage;
use App\Modules\Identity\Enums\UserStatus;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Reminds people of training with a due date, with one email per person. Nobody is asked for a course that is closed to them. */
class RemindLearners
{
    public function handle(Company $company): void
    {
        $today = LocalTime::today();

        Enrollment::query()->with(['member.user', 'course'])->where('company_id', $company->id)->where('status', EnrollmentStatus::Active)
            ->where('due_on', '<=', LocalTime::now()->addDays(ReminderStage::DAYS_BEFORE)->toDateString())->where('reminder_stage', '<', ReminderStage::LAST)
            ->whereIn('course_id', Course::query()->availableTo($company)->select('courses.id'))
            ->whereRelation('member', 'membership_status', MembershipStatus::Active)->whereRelation('member.user', 'status', UserStatus::Active)
            ->get()
            ->filter(fn (Enrollment $enrollment): bool => $this->stage($enrollment, $today) > $enrollment->reminder_stage)
            ->groupBy('company_member_id')
            ->each(fn (Collection $enrollments) => $this->remind($company, $enrollments, $today));
    }

    /** @param  Collection<int, Enrollment>  $enrollments  of one person */
    private function remind(Company $company, Collection $enrollments, string $today): void
    {
        DB::transaction(function () use ($company, $enrollments, $today): void {
            // Whoever changes the row sends the reminder, so that a second run sends nothing.
            $told = $enrollments->filter(fn (Enrollment $enrollment): bool => Enrollment::query()->whereKey($enrollment->id)
                ->where('status', EnrollmentStatus::Active)->where('due_on', $enrollment->due_on->toDateString())->where('reminder_stage', $enrollment->reminder_stage)
                ->update(['reminder_stage' => $this->stage($enrollment, $today)]) === 1);

            if ($told->isEmpty()) {
                return;
            }

            $told->first()->member->user->notify(new TrainingReminder($company->id, $company->name, $told->sortBy('due_on')
                ->map(fn (Enrollment $enrollment): array => ['course' => $enrollment->course->title, 'due' => $enrollment->due_on->toDateString(), 'isLate' => $enrollment->isOverdue()])->values()->all()));
        });
    }

    private function stage(Enrollment $enrollment, string $today): int
    {
        return ReminderStage::of($enrollment->due_on->toDateString(), $enrollment->enrolled_at->local()->toDateString(), $today);
    }
}
