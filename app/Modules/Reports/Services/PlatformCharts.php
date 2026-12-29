<?php

namespace App\Modules\Reports\Services;

use App\Modules\Certificates\Models\Certificate;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Learning\Data\Progress;
use App\Modules\Reports\Data\Trend;
use App\Modules\Reports\Enums\Period;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;

/** What the charts of the platform overview show, over all practices. Only for platform admins. */
class PlatformCharts
{
    private const int ROWS = 10;

    private const int LATEST = 6;

    private const int ENDING_DAYS = 90;

    private const int LATELY_DAYS = 30;

    /** @return array{steps: list<array{short: string, long: string}>, trends: array{enrolled: Trend, finished: Trend}} */
    public function activity(Period $period): array
    {
        $now = LocalTime::now();

        return [
            'steps' => array_map(fn (CarbonImmutable $step): array => $period->describe($step, $now), $period->steps($now)),
            'trends' => [
                'enrolled' => $this->trend('Enrolled', $this->enrollments(), 'enrolled_at', $period, $now),
                'finished' => $this->trend('Finished', $this->enrollments()->where('status', EnrollmentStatus::Completed), 'completed_at', $period, $now),
            ],
        ];
    }

    /** @return array{joined: int, certificates: int} what was added in the last 30 days */
    public function lately(): array
    {
        $since = CarbonImmutable::now()->subDays(self::LATELY_DAYS);

        return [
            'joined' => CompanyMember::query()->where('membership_status', MembershipStatus::Active)->where('joined_at', '>=', $since)->distinct()->count('user_id'),
            'certificates' => Certificate::query()->where('completed_at', '>=', $since)->count(),
        ];
    }

    /** @return array{finished: int, active: int, paused: int} */
    public function standing(): array
    {
        $counts = $this->enrollments()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');

        return ['finished' => (int) $counts->get('completed'), 'active' => (int) $counts->get('active'), 'paused' => (int) $counts->get('suspended')];
    }

    /** @return Collection<int, array{id: int, name: string, progress: Progress}> those with the most enrollments */
    public function courses(): Collection
    {
        return $this->progressBy($this->enrollments()->join('courses', 'courses.id', '=', 'enrollments.course_id'), 'courses.id', 'courses.title');
    }

    /** @return Collection<int, array{id: int, name: string, progress: Progress}> those with the most enrollments */
    public function trainingRoles(): Collection
    {
        return $this->progressBy(
            $this->enrollments()->join('company_members', 'company_members.id', '=', 'enrollments.company_member_id')->join('training_roles', 'training_roles.id', '=', 'company_members.training_role_id'),
            'training_roles.id', 'training_roles.name',
        );
    }

    /** @return Collection<int, array{name: string, progress: Progress}> how many active practices of each partner have a package */
    public function partners(): Collection
    {
        $count = fn (Builder $practices): Collection => $practices->where('status', CompanyStatus::Active)->toBase()->groupBy('partner')->selectRaw('partner, count(*) as total')->pluck('total', 'partner');
        $all = $count(Company::query());
        $paying = $count(Company::query()->whereHas('entitlements', fn (Builder $entitlement) => $entitlement->effective()));

        return collect(MarketplacePartner::cases())->filter(fn (MarketplacePartner $partner): bool => $all->has($partner->value))
            ->map(fn (MarketplacePartner $partner): array => ['name' => $partner->label(), 'progress' => new Progress((int) $paying->get($partner->value), (int) $all->get($partner->value))])
            ->sortByDesc(fn (array $row): int => $row['progress']->total)->values();
    }

    /** @return array<string, array{practices: int, people: int}> active practices by state code; an empty code when it is not known */
    public function states(): array
    {
        $people = CompanyMember::query()->where('membership_status', MembershipStatus::Active)->groupBy('company_id')->selectRaw('company_id, count(*) as people');

        return Company::query()->where('status', CompanyStatus::Active)->leftJoinSub($people, 'members', 'members.company_id', '=', 'companies.id')
            ->groupByRaw("coalesce(state_code, '')")->selectRaw("coalesce(state_code, '') as state, count(*) as practices, coalesce(sum(people), 0) as people")
            ->orderByDesc('practices')->orderBy('state')->toBase()->get()
            ->mapWithKeys(fn (object $row): array => [$row->state => ['practices' => (int) $row->practices, 'people' => (int) $row->people]])->all();
    }

    /**
     * Practices whose access ends soon and that have bought nothing that goes on after it.
     *
     * @return Collection<int, array{name: string, ends: CarbonImmutable, days: int}>
     */
    public function endingPackages(): Collection
    {
        $now = CarbonImmutable::now();

        return CompanyEntitlement::query()->join('companies', 'companies.id', '=', 'company_entitlements.company_id')->where('companies.status', CompanyStatus::Active)
            ->where('company_entitlements.status', EntitlementStatus::Active)->whereNull('missing_since')
            ->where(fn (Builder $end) => $end->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->groupBy('companies.id', 'companies.name')->selectRaw('companies.name, max(ends_at) as ends')
            ->havingRaw('sum(ends_at is null) = 0 and min(starts_at) <= ? and max(ends_at) <= ?', [$now, $now->addDays(self::ENDING_DAYS)])
            ->orderBy('ends')->orderBy('companies.name')->toBase()->get()
            ->map(function (object $row): array {
                $ends = CarbonImmutable::parse($row->ends);

                return ['name' => $row->name, 'ends' => $ends, 'days' => (int) CarbonImmutable::parse(LocalTime::today())->diffInDays($ends->local()->toDateString())];
            });
    }

    /** @return Models<int, Certificate> */
    public function latestCertificates(): Models
    {
        return Certificate::query()->select(['id', 'learner_name', 'course_title', 'company_name', 'completed_at'])->orderByDesc('completed_at')->orderByDesc('id')->limit(self::LATEST)->get();
    }

    /** @return Builder<Enrollment> as everywhere on overviews, those that were withdrawn do not count */
    private function enrollments(): Builder
    {
        return Enrollment::query()->where('enrollments.status', '!=', EnrollmentStatus::Withdrawn);
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $records */
    private function trend(string $name, Builder $records, string $column, Period $period, CarbonImmutable $now): Trend
    {
        $steps = $period->steps($now);
        $before = $records->clone()->where($column, '>=', $period->before($steps[0])->utc())->where($column, '<', $period->before($now)->utc())->count();
        $records->where($column, '>=', $steps[0]->utc())->where($column, '<=', $now->utc());

        // The database knows only UTC, so it is told where each step begins and ends.
        foreach ($steps as $index => $step) {
            $end = $steps[$index + 1] ?? $now->addSecond();
            $records->selectRaw("sum({$column} >= ? and {$column} < ?) as step_{$index}", [$step->utc(), $end->utc()]);
        }

        return new Trend($name, array_map(intval(...), array_values((array) $records->toBase()->first())), $before);
    }

    /**
     * @param  Builder<Enrollment>  $enrollments
     * @return Collection<int, array{id: int, name: string, progress: Progress}>
     */
    private function progressBy(Builder $enrollments, string $id, string $name): Collection
    {
        return $enrollments->groupBy($id, $name)->selectRaw("{$id} as id, {$name} as name, count(*) as total, sum(enrollments.status = ?) as finished", [EnrollmentStatus::Completed->value])
            ->orderByDesc('total')->orderBy('name')->limit(self::ROWS)->toBase()->get()
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => $row->name, 'progress' => new Progress((int) $row->finished, (int) $row->total)]);
    }
}
