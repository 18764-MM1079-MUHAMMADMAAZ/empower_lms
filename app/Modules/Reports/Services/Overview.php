<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Data\Progress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The numbers on the first pages of managers and platform admins. */
class Overview
{
    private const int COURSES = 10;

    private const int DAYS = 30;

    public function __construct(private readonly PeopleAccess $people) {}

    /**
     * Only about people whom the reader may see in reports.
     *
     * @return array{numbers: array<string, int|string>, courses: Collection<int, array{title: string, progress: Progress, open: int}>}
     */
    public function ofCompany(User $reader, Company $company): array
    {
        $members = fn (): Builder => $this->people->reportable($reader, $company->id)->where('membership_status', MembershipStatus::Active);
        $enrollments = fn (): Builder => Enrollment::query()->where('enrollments.company_id', $company->id)->whereIn('company_member_id', $members()->select('company_members.id'));
        $counts = $this->byStatus($enrollments());

        return [
            'numbers' => [
                'Active people' => $members()->count(),
                'Unfinished courses' => $counts['open'],
                'Finished in the last '.self::DAYS.' days' => $enrollments()->where('completed_at', '>=', now()->subDays(self::DAYS))->count(),
                'Finished of all courses' => $counts['open'] + $counts['finished'] === 0 ? '–' : intdiv(100 * $counts['finished'], $counts['open'] + $counts['finished']).'%',
            ],
            'courses' => $enrollments()->join('courses', 'courses.id', '=', 'enrollments.course_id')->where('enrollments.status', '!=', EnrollmentStatus::Withdrawn)
                ->groupBy('courses.id', 'courses.title')->selectRaw("courses.title, count(*) as total, sum(enrollments.status = 'completed') as finished")
                ->orderByRaw('count(*) - sum(enrollments.status = ?) desc', [EnrollmentStatus::Completed->value])->orderBy('courses.title')->limit(self::COURSES)->toBase()->get()
                ->map(fn (object $row): array => ['title' => $row->title, 'progress' => new Progress((int) $row->finished, (int) $row->total), 'open' => (int) $row->total - (int) $row->finished]),
        ];
    }

    /** @return array<string, int> for platform admins */
    public function ofPlatform(): array
    {
        $counts = $this->byStatus(Enrollment::query());

        return [
            'Active practices' => Company::query()->where('status', CompanyStatus::Active)->count(),
            'With a training package' => Company::query()->where('status', CompanyStatus::Active)->whereHas('entitlements', fn (Builder $entitlement) => $entitlement->effective())->count(),
            'Active people' => CompanyMember::query()->where('membership_status', MembershipStatus::Active)->distinct()->count('user_id'),
            'Unfinished courses' => $counts['open'],
            'Finished courses' => $counts['finished'],
            'Certificates' => Certificate::query()->count(),
        ];
    }

    /** @return Collection<int, array{name: string, progress: Progress, open: int}> the active practices that are furthest behind, for platform admins */
    public function practicesBehind(): Collection
    {
        return Enrollment::query()->join('companies', 'companies.id', '=', 'enrollments.company_id')->where('companies.status', CompanyStatus::Active)
            ->where('enrollments.status', '!=', EnrollmentStatus::Withdrawn)->groupBy('companies.id', 'companies.name')
            ->selectRaw('companies.name, count(*) as total, sum(enrollments.status = ?) as finished', [EnrollmentStatus::Completed->value])
            ->havingRaw('total > finished')->orderByRaw('total - finished desc')->orderBy('companies.name')->limit(self::COURSES)->toBase()->get()
            ->map(fn (object $row): array => ['name' => $row->name, 'progress' => new Progress((int) $row->finished, (int) $row->total), 'open' => (int) $row->total - (int) $row->finished]);
    }

    /**
     * @param  Builder<Enrollment>  $enrollments
     * @return array{open: int, finished: int}
     */
    private function byStatus(Builder $enrollments): array
    {
        $counts = $enrollments->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');

        return ['open' => (int) $counts->get('active') + (int) $counts->get('suspended'), 'finished' => (int) $counts->get('completed')];
    }
}
