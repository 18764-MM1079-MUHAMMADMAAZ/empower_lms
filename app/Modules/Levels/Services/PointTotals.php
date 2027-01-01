<?php

namespace App\Modules\Levels\Services;

use App\Models\User;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Levels\Data\Level;
use App\Modules\Levels\Enums\PointSource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Counts points from what the LMS keeps for good about learning. No total is stored, so none can be
 * wrong, and what was done before levels existed counts too.
 */
class PointTotals
{
    /** @return array<string, int> how often, by the value of each PointSource, in every practice of the person */
    public function countsOf(User $user): array
    {
        $counts = $this->counts(fn (Builder $query) => $query->where('company_members.user_id', $user->id))
            ->groupBy('source')->selectRaw('source, sum(amount) as amount')->pluck('amount', 'source');

        return array_map(intval(...), [...array_fill_keys(array_column(PointSource::cases(), 'value'), 0), ...$counts->all()]);
    }

    /** @param  array<string, int>  $counts  from countsOf() */
    public function level(array $counts): Level
    {
        return new Level(array_sum(array_map(fn (PointSource $source): int => $source->points() * $counts[$source->value], PointSource::cases())));
    }

    /**
     * The active people of a practice with points from this practice, the best first. The same points share a rank.
     *
     * @return Collection<int, object{user_id: int, name: string, points: int, rank: int}>
     */
    public function leaderboard(Company $company): Collection
    {
        $worth = implode(' ', array_map(fn (PointSource $source): string => "when '{$source->value}' then {$source->points()}", PointSource::cases()));

        $rows = $this->counts(fn (Builder $query) => $query->where('company_members.company_id', $company->id)->where('company_members.membership_status', MembershipStatus::Active))
            ->join('users', 'users.id', '=', 'counts.user_id')->groupBy('users.id', 'users.name')
            ->selectRaw("users.id as user_id, users.name, sum(amount * case source {$worth} end) as points")
            ->orderByDesc('points')->orderBy('users.name')->orderBy('users.id')->get();
        $rank = 0;

        return $rows->map(function (object $row, int $index) use ($rows, &$rank): object {
            $rank = $index > 0 && $rows[$index - 1]->points === $row->points ? $rank : $index + 1;

            return (object) ['user_id' => (int) $row->user_id, 'name' => $row->name, 'points' => (int) $row->points, 'rank' => $rank];
        });
    }

    /**
     * One row per person and source.
     *
     * @param  callable(Builder): Builder  $whose  limits company_members
     */
    private function counts(callable $whose): Builder
    {
        $enrollments = fn (): Builder => $whose(DB::table('company_members')->join('enrollments', 'enrollments.company_member_id', '=', 'company_members.id'))->groupBy('company_members.user_id');
        $select = fn (Builder $query, PointSource $source, string $amount): Builder => $query->selectRaw("company_members.user_id, '{$source->value}' as source, {$amount} as amount");

        $all = $select($enrollments()->join('lesson_progress', 'lesson_progress.enrollment_id', '=', 'enrollments.id')->whereNotNull('lesson_progress.completed_at'), PointSource::Lesson, 'count(*)')
            // A quiz counts once for each time that someone takes the course.
            ->unionAll($select($enrollments()->join('quiz_attempts', 'quiz_attempts.enrollment_id', '=', 'enrollments.id')->where('quiz_attempts.passed', true), PointSource::Quiz, 'count(distinct enrollments.id, quiz_attempts.quiz_id)'))
            ->unionAll($select($enrollments()->whereNotNull('enrollments.completed_at'), PointSource::Course, 'count(*)'))
            ->unionAll($select($whose(DB::table('company_members')->join('policy_acceptances', 'policy_acceptances.company_member_id', '=', 'company_members.id'))->groupBy('company_members.user_id'), PointSource::Policy, 'count(*)'));

        return DB::query()->fromSub($all, 'counts');
    }
}
