<?php

namespace Tests\Feature;

use App\Modules\Certificates\Actions\IssueCertificate;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Reports\Enums\Period;
use App\Modules\Reports\Services\PlatformCharts;
use Database\Seeders\DemoActivitySeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class PlatformOverviewTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private PlatformCharts $charts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->travelTo(Carbon::parse('2026-06-10 12:00:00', 'America/New_York')->utc());
        $this->charts = app(PlatformCharts::class);
    }

    /**
     * The moments are US Eastern time, as on the page.
     *
     * @param  array<string, mixed>  $values
     */
    private function enroll(CompanyMember $member, string $enrolledAt, ?string $finishedAt = null, array $values = []): Enrollment
    {
        $utc = fn (string $moment): Carbon => Carbon::parse($moment, 'America/New_York')->utc();

        return Enrollment::factory()->for($member, 'member')->create(['enrolled_at' => $utc($enrolledAt), ...($finishedAt === null ? [] : ['status' => EnrollmentStatus::Completed, 'completed_at' => $utc($finishedAt)]), ...$values]);
    }

    public function test_the_page_is_complete_without_any_training(): void
    {
        $page = Livewire::actingAs($this->platformAdmin())->test('pages::platform.overview')->assertOk()
            ->assertSee(['Nothing is waiting for you', 'Getting started', '0 of 4 done', 'Nobody is enrolled yet'])->assertDontSee(['Latest certificates', 'Where training stands', 'Where practices are']);

        CompanyEntitlement::factory()->create();
        Course::factory()->create();
        $page->call('$refresh')->assertSee(['3 of 4 done', 'Where practices are']);

        $this->enroll(CompanyMember::factory()->create(), '2026-06-01');
        $page->call('$refresh')->assertDontSee('Getting started')->assertSee(['Where training stands', 'No certificates yet']);
    }

    public function test_activity_falls_in_the_right_step_and_is_compared_with_the_same_time_before(): void
    {
        $member = CompanyMember::factory()->create(['joined_at' => '2026-06-10 08:00:00']);

        foreach (['2025-06-10 11:00:00', '2025-06-10 13:00:00', '2025-06-30 23:59:59', '2025-07-01 00:00:00', '2026-05-31 23:59:59', '2026-06-01 00:00:00', '2026-06-10 11:59:00', '2026-06-11 09:00:00'] as $at) {
            $this->enroll($member, $at);
        }
        $this->enroll($member, '2026-06-02', values: ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_at' => now()]);
        $this->enroll($member, '2025-01-01', '2026-06-09 10:00:00');

        $year = $this->charts->activity(Period::Months);
        $this->assertSame([1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 2], $year['trends']['enrolled']->values);
        // The year before ends at the same moment: what came later in June 2025 is not in it.
        $this->assertSame(2, $year['trends']['enrolled']->before);
        $this->assertSame(100, $year['trends']['enrolled']->change());
        $this->assertSame([['short' => 'Jul', 'long' => 'July 2025'], ['short' => 'Jun', 'long' => 'June 2026, so far']], [$year['steps'][0], $year['steps'][11]]);
        $this->assertSame([1, null], [$year['trends']['finished']->total(), $year['trends']['finished']->change()]);
        $this->assertSame(['joined' => 1, 'certificates' => 0], $this->charts->lately());

        $days = $this->charts->activity(Period::Days);
        $this->assertCount(30, $days['steps']);
        $this->assertSame([3, 1, 1], [$days['trends']['enrolled']->total(), $days['trends']['enrolled']->values[29], $days['trends']['finished']->values[28]]);

        $weeks = $this->charts->activity(Period::Weeks);
        $this->assertSame([13, 'Jun 4 – Jun 10, 2026', 1], [count($weeks['steps']), $weeks['steps'][12]['long'], $weeks['trends']['enrolled']->values[12]]);
        $this->assertSame(2, $weeks['trends']['enrolled']->values[11]);
    }

    public function test_training_is_counted_by_status_course_and_role(): void
    {
        $member = CompanyMember::factory()->create();
        [$privacy, $safety] = [Course::factory()->create(['title' => 'Privacy']), Course::factory()->create(['title' => 'Safety'])];
        $this->enroll($member, '2026-05-01', '2026-05-09', ['course_id' => $privacy->id]);
        $this->enroll(CompanyMember::factory()->create(['training_role_id' => $member->training_role_id]), '2026-05-01', values: ['course_id' => $privacy->id]);
        $this->enroll($member, '2026-05-01', values: ['course_id' => $safety->id, 'status' => EnrollmentStatus::Suspended, 'suspended_at' => now()]);
        $this->enroll(CompanyMember::factory()->create(), '2026-05-01', values: ['course_id' => $safety->id, 'status' => EnrollmentStatus::Withdrawn, 'withdrawn_at' => now()]);

        $this->assertSame(['finished' => 1, 'active' => 1, 'paused' => 1], $this->charts->standing());
        $this->assertSame([['Privacy', 1, 2], ['Safety', 0, 1]], $this->charts->courses()->map(fn (array $row): array => [$row['name'], $row['progress']->done, $row['progress']->total])->all());
        $this->assertSame([[1, 3]], $this->charts->trainingRoles()->map(fn (array $row): array => [$row['progress']->done, $row['progress']->total])->all());

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.overview')->assertSee('33%')
            ->set('by', 'courses')->assertSee(['Courses with the most enrollments first.', 'Privacy'])->assertSeeHtml(e(route('platform.reports', ['report' => 'enrollments', 'courseId' => $privacy->id])))
            ->set('by', 'roles')->assertSee('Training roles with the most enrollments first.')
            ->set('by', 'anything')->assertSee('Practices with the most unfinished training first.');
    }

    public function test_practices_are_counted_by_state_and_partner(): void
    {
        $texas = Company::factory()->create();
        CompanyMember::factory()->count(2)->for($texas)->create();
        CompanyEntitlement::factory()->for($texas)->create();
        Company::factory()->create();
        Company::factory()->create(['state_code' => null, 'partner' => MarketplacePartner::CareCloud]);
        Company::factory()->create(['state_code' => 'NJ', 'status' => CompanyStatus::Suspended]);

        $this->assertEquals(['TX' => ['practices' => 2, 'people' => 2], '' => ['practices' => 1, 'people' => 0]], $this->charts->states());
        $this->assertSame([['talkEHR', 1, 2], ['CareCloud', 0, 1]], $this->charts->partners()->map(fn (array $row): array => [$row['name'], $row['progress']->done, $row['progress']->total])->all());
        Livewire::actingAs($this->platformAdmin())->test('pages::platform.overview')->assertSee(['State not known', 'Texas: 2 practices, 2 people']);
    }

    public function test_only_packages_that_really_end_soon_are_listed(): void
    {
        $package = fn (string $name, ?string $ends, array $values = []): CompanyEntitlement => CompanyEntitlement::factory()->for(Company::factory()->create(['name' => $name]))->create(['ends_at' => $ends, ...$values]);
        $package('Later', '2026-08-01 04:00:00');
        $package('Soon', '2026-06-15 08:00:00');
        $package('Far away', '2026-12-01');
        $package('Without an end', null);
        $package('Already over', '2026-06-01');
        $package('Cancelled', '2026-06-20', ['status' => EntitlementStatus::Revoked]);
        $renewed = $package('Renewed', '2026-06-20');
        CompanyEntitlement::factory()->for($renewed->company)->create(['starts_at' => '2026-06-20', 'ends_at' => '2027-06-20']);

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.overview')->assertSee('Training packages that end within 30 days')->assertDontSee('Nothing is waiting for you');
        $this->assertSame([['Soon', 5], ['Later', 52]], $this->charts->endingPackages()->map(fn (array $row): array => [$row['name'], $row['days']])->all());
    }

    public function test_the_newest_certificates_come_first(): void
    {
        foreach (range(1, 7) as $day) {
            app(IssueCertificate::class)->for($this->enroll(CompanyMember::factory()->create(), '2026-05-01', "2026-05-0{$day}"));
        }

        $this->assertSame(['2026-05-07', '2026-05-06', '2026-05-05', '2026-05-04', '2026-05-03', '2026-05-02'], $this->charts->latestCertificates()->map(fn ($certificate): string => $certificate->completed_at->toDateString())->all());
    }

    public function test_the_period_can_be_chosen_and_nonsense_shows_a_year(): void
    {
        $this->enroll(CompanyMember::factory()->create(), '2026-03-01');

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.overview')
            ->assertSee('in the 12 months before')->set('period', '30-days')->assertSee(['in the 30 days before', 'Choose a longer time.'])
            ->set('period', 'anything')->assertSee('in the 12 months before')->assertDontSee('Choose a longer time.');
    }

    public function test_the_made_up_activity_fills_the_page_and_is_added_only_once(): void
    {
        $this->seed(DemoActivitySeeder::class);
        $enrollments = Enrollment::query()->count();
        $this->seed(DemoActivitySeeder::class);

        $this->assertSame($enrollments, Enrollment::query()->count());
        Livewire::actingAs($this->platformAdmin())->test('pages::platform.overview')->assertOk()->assertSee(['Demo Maple Grove Family Medicine', 'Latest certificates'])->set('by', 'courses')->assertSee('HIPAA Privacy and Security (demo)');
    }
}
