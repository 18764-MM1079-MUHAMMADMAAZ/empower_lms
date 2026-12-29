<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Data\Trend;
use App\Modules\Reports\Enums\Period;
use App\Modules\Reports\Enums\ReportKind;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** One course of the report "Completion by course", month by month. */
class CourseMonths
{
    public function __construct(private readonly ReportBuilder $reports, private readonly TrendCounter $trends) {}

    /**
     * About the same people as the report. Its dates are left out: the months take their place.
     *
     * @param  int|null  $companyId  null for all companies; from the open practice, never from the browser
     * @return array{steps: list<array{short: string, long: string}>, enrolled: Trend, finished: Trend}
     *
     * @throws AuthorizationException
     */
    public function of(int $courseId, User $reader, ?int $companyId, ReportFilters $filters): array
    {
        $filters = ReportFilters::of([...$filters->toArray(), 'courseId' => $courseId, 'from' => null, 'until' => null]);
        $ids = $this->reports->query(ReportKind::Courses, $reader, $companyId, $filters)
            ->cloneWithout(['columns', 'groups', 'orders'])->cloneWithoutBindings(['select', 'order'])->select('e.id');
        $enrollments = fn (): Builder => Enrollment::query()->whereIn('id', $ids);
        $now = LocalTime::now();
        $period = Period::Months;

        return [
            'steps' => array_map(fn (CarbonImmutable $step): array => $period->describe($step, $now), $period->steps($now)),
            'enrolled' => $this->trends->count('Enrolled', $enrollments(), 'enrolled_at', $period, $now),
            'finished' => $this->trends->count('Finished', $enrollments()->where('status', EnrollmentStatus::Completed), 'completed_at', $period, $now),
        ];
    }
}
