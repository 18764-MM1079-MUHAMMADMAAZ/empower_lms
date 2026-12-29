<?php

namespace Tests\Feature;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\Period;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Services\PlatformCharts;
use App\Modules\Reports\Services\ReportBuilder;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

/** Moments are stored in UTC; days are those of US Eastern time. */
class LocalTimeTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_a_day_ends_at_midnight_in_the_east_in_winter_and_in_summer(): void
    {
        foreach (['2027-01-11 04:59' => '2027-01-10', '2027-01-11 05:00' => '2027-01-11', '2027-07-11 03:59' => '2027-07-10', '2027-07-11 04:00' => '2027-07-11'] as $moment => $day) {
            $this->travelTo($moment);
            $this->assertSame($day, LocalTime::today(), $moment);
        }

        // The clocks change: one day has 23 hours, another 25.
        $this->assertSame(['2027-03-14 05:00', '2027-03-15 04:00'], [LocalTime::startOf('2027-03-14')->format('Y-m-d H:i'), LocalTime::endOf('2027-03-14')->format('Y-m-d H:i')]);
        $this->assertSame(['2027-11-07 04:00', '2027-11-08 05:00'], [LocalTime::startOf('2027-11-07')->format('Y-m-d H:i'), LocalTime::endOf('2027-11-07')->format('Y-m-d H:i')]);
    }

    public function test_reports_filter_and_show_local_days(): void
    {
        // 9 pm on March 9 in New York is already March 10 in UTC.
        $enrollment = Enrollment::factory()->create(['enrolled_at' => '2027-03-10 02:00:00']);
        $builder = app(ReportBuilder::class);
        $admin = $this->platformAdmin();
        $rows = fn (string $day) => $builder->query(ReportKind::Enrollments, $admin, null, ReportFilters::of(['from' => $day, 'until' => $day]))->get();

        $this->assertSame([[$enrollment->id], []], [$rows('2027-03-09')->pluck('row_id')->all(), $rows('2027-03-10')->all()]);
        $this->assertSame('2027-03-09', $builder->row(ReportKind::Enrollments, $rows('2027-03-09')->sole(), $builder->columns(ReportKind::Enrollments, true))['enrolled']);
        $this->assertSame('2027-03-10 02:00:00', $enrollment->fresh()->enrolled_at->format('Y-m-d H:i:s'));
    }

    public function test_the_audit_log_filters_and_shows_local_time(): void
    {
        $company = Company::factory()->create(['name' => 'Riverside']);
        (new AuditLog)->forceFill(['action' => AuditAction::cases()[0], 'company_id' => $company->id, 'subject_type' => 'company', 'subject_id' => $company->id, 'created_at' => '2027-03-10 02:00:00'])->save();

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.audit')->set('practice', 'River')->assertSee('Mar 9, 2027 21:00')
            ->set(['from' => '2027-03-09', 'until' => '2027-03-09'])->assertSee('Mar 9, 2027 21:00')
            ->set(['until' => '', 'from' => '2027-03-10'])->assertSee('Nothing found');
    }

    public function test_charts_count_by_local_day_also_when_the_clocks_change(): void
    {
        $this->travelTo('2027-03-15 16:00:00');

        // The last second of March 13, the first of March 14, the last of March 14 and the first of March 15.
        foreach (['2027-03-14 04:59:59', '2027-03-14 05:00:00', '2027-03-15 03:59:59', '2027-03-15 04:00:00'] as $moment) {
            Enrollment::factory()->create(['enrolled_at' => $moment, 'status' => EnrollmentStatus::Active]);
        }

        $activity = app(PlatformCharts::class)->activity(Period::Days);
        $this->assertSame([1, 2, 1], array_slice($activity['trends']['enrolled']->values, -3));
        $this->assertSame('Mar 15', $activity['steps'][29]['short']);
    }

    public function test_daily_work_that_depends_on_the_day_starts_after_local_midnight(): void
    {
        $this->travelTo('2027-01-11 12:00:00');
        $times = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => in_array($event->description, ['apply-assignment-rules', 'finish-done-courses'], true))
            ->map(fn (Event $event): string => CarbonImmutable::instance($event->nextRunDate())->utc()->format('H:i'))->sort()->values()->all();

        $this->assertSame(['05:15', '06:00'], $times);
    }
}
