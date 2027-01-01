<?php

namespace App\Modules\Badges\Services;

use App\Models\User;
use App\Modules\Badges\Enums\Badge;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Policies\Models\PolicyAcceptance;
use App\Modules\Quizzes\Models\QuizAttempt;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The badges of a person, from every practice. They are read from what the LMS keeps for good about
 * their learning, so nothing has to be handed out, and what was done before badges existed counts too.
 */
class EarnedBadges
{
    /** @return array<string, CarbonInterface> since when, by the value of the badge, newest first */
    public function of(User $user): array
    {
        $members = CompanyMember::query()->where('user_id', $user->id)->select('id');
        $enrollments = Enrollment::query()->whereIn('company_member_id', $members)->select('id');
        $finished = Enrollment::query()->whereIn('company_member_id', $members)->whereNotNull('completed_at')->orderBy('completed_at')->orderBy('id')->get();
        $quizzes = fn (): Builder => QuizAttempt::query()->whereIn('enrollment_id', $enrollments);

        $earned = array_filter([
            Badge::FirstLesson->value => $this->date(LessonProgress::query()->whereIn('enrollment_id', $enrollments)->min('completed_at')),
            Badge::Graduate->value => $this->date(Certificate::query()->where('user_id', $user->id)->min('completed_at')),
            Badge::FirstTry->value => $this->date($quizzes()->where('number', 1)->where('passed', true)->min('submitted_at')),
            Badge::FullMarks->value => $this->date($quizzes()->where('score_percent', 100)->min('submitted_at')),
            Badge::WellRead->value => $this->date(PolicyAcceptance::query()->whereIn('company_member_id', $members)->min('accepted_at')),
            ...$this->forCourses($finished),
        ]);
        uasort($earned, fn (CarbonInterface $one, CarbonInterface $other): int => $other <=> $one);

        return $earned;
    }

    /**
     * @param  Collection<int, Enrollment>  $finished  the oldest first
     * @return array<string, ?CarbonInterface>
     */
    private function forCourses(Collection $finished): array
    {
        return [
            Badge::FirstCourse->value => $finished->first()?->completed_at,
            Badge::SameDay->value => $finished->first(fn (Enrollment $enrollment): bool => $enrollment->completed_at->local()->isSameDay($enrollment->enrolled_at->local()))?->completed_at,
            Badge::AheadOfTime->value => $finished->first(fn (Enrollment $enrollment): bool => $enrollment->due_on !== null
                && $enrollment->completed_at->local()->toDateString() <= $enrollment->due_on->copy()->subDays(Badge::DAYS_EARLY)->toDateString())?->completed_at,
            Badge::HighFive->value => $finished->unique('course_id')->values()->get(Badge::COURSES - 1)?->completed_at,
            Badge::Refreshed->value => $finished->first(fn (Enrollment $enrollment): bool => $enrollment->cycle > 1)?->completed_at,
        ];
    }

    private function date(?string $time): ?CarbonInterface
    {
        return $time === null ? null : CarbonImmutable::parse($time);
    }
}
