<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Levels\Data\Level;
use App\Modules\Levels\Services\PointTotals;
use App\Modules\Policies\Actions\AcceptPolicy;
use App\Modules\Policies\Actions\ManagePolicy;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class LevelTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $ann;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Able']));
    }

    private function finish(CompanyMember $member, int $courses = 1): void
    {
        Enrollment::factory()->count($courses)->for($member, 'member')->create(['status' => EnrollmentStatus::Completed, 'completed_at' => now()]);
    }

    private function points(CompanyMember $member): int
    {
        return app(PointTotals::class)->level(app(PointTotals::class)->countsOf($member->user))->points;
    }

    #[DataProvider('levels')]
    public function test_levels_begin_at_their_points(int $points, int $number, int $percent, ?int $toNext): void
    {
        $level = new Level($points);

        $this->assertSame([$number, $percent, $toNext], [$level->number, $level->percent(), $level->pointsToNext()]);
    }

    /** @return array<string, array{int, int, int, ?int}> */
    public static function levels(): array
    {
        return [
            'nothing yet' => [0, 1, 0, 50],
            'just before' => [49, 1, 98, 1],
            'exactly' => [50, 2, 0, 100],
            'half way' => [100, 2, 50, 50],
            'the last but one' => [21749, 29, 99, 1],
            'the highest' => [21750, 30, 100, null],
            'beyond' => [99999, 30, 100, null],
        ];
    }

    public function test_learning_gives_points_once(): void
    {
        $this->actingAs($this->ann->user)->get(route('levels'))->assertOk()->assertSee(['Level 1', '0 points so far', '50 more points to level 2']);

        $course = Course::factory()->create();
        $lesson = Lesson::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->for($course)->create();
        $quiz = Quiz::factory()->create();
        foreach ([1 => false, 2 => true, 3 => true] as $number => $passed) {
            DB::table('quiz_attempts')->insert(['enrollment_id' => $enrollment->id, 'quiz_id' => $quiz->id, 'number' => $number, 'pass_percent' => 80, 'questions' => '[]', 'answers' => '[]', 'started_at' => now(), 'submitted_at' => now(), 'passed' => $passed]);
        }
        $this->assertSame(25, $this->points($this->ann));

        app(RecordLesson::class)->complete($this->ann->user, $this->company, $enrollment->id, $lesson->id);
        $this->assertSame(135, $this->points($this->ann));

        $admin = $this->platformAdmin();
        $policy = app(ManagePolicy::class)->create(null, 'Phone policy', $admin);
        app(ManagePolicy::class)->save($policy, 'Phone policy', 'No phones.', null, $admin);
        app(ManagePolicy::class)->publish($policy, true, $admin);
        app(AcceptPolicy::class)->handle($this->ann->user, $this->company, $policy->id, 1);
        app(AcceptPolicy::class)->handle($this->ann->user, $this->company, $policy->id, 1);

        $this->assertSame(150, $this->points($this->ann));
        $this->get(route('levels'))->assertSee(['Level 3', '150 points so far']);
        $this->get(route('dashboard'))->assertSee('aria-label="My level: 3"', false);
        $this->assertSame(0, $this->points($this->member($this->company)));
    }

    public function test_points_come_from_every_practice_and_stay(): void
    {
        $this->finish($this->ann);
        $this->finish($this->member(Company::factory()->create(), user: $this->ann->user), 2);
        app(SuspendMembership::class)->handle($this->ann, SuspensionReason::RemovedByCompany);

        $this->assertSame(300, $this->points($this->ann));
        $this->get(route('levels'))->assertRedirect(route('login'));
    }

    public function test_the_leaderboard_ranks_the_active_people_of_this_practice_by_what_they_did_here(): void
    {
        $lakeside = Company::factory()->create(['name' => 'Lakeside']);
        $member = fn (string $name): CompanyMember => $this->member($this->company, user: User::factory()->create(['name' => $name]));
        [$ben, $cat, $gone, $none] = [$member('Ben Best'), $member('Cat Close'), $member('Gone Girl'), $member('Nil Nobody')];
        $this->finish($ben, 3);
        $this->finish($cat);
        $this->finish($this->ann);
        $this->finish($gone, 9);
        $this->finish($this->member($lakeside, user: $this->ann->user), 5);
        $this->finish($this->member($lakeside, user: User::factory()->create(['name' => 'Zoe Stranger'])), 9);
        app(SuspendMembership::class)->handle($gone, SuspensionReason::RemovedByCompany);

        $rows = app(PointTotals::class)->leaderboard($this->company);
        $this->assertSame([[1, 'Ben Best', 300], [2, 'Ann Able', 100], [2, 'Cat Close', 100]], $rows->map(fn (object $row): array => [$row->rank, $row->name, $row->points])->all());
        $this->assertNotContains($none->user_id, $rows->pluck('user_id'));
    }

    public function test_staff_see_the_leaderboard_only_when_a_practice_admin_shows_it(): void
    {
        $admin = $this->member($this->company, AccessRole::CompanyAdmin);
        $this->finish($this->ann);
        $this->finish($this->member($this->company, user: User::factory()->create(['name' => 'Ben Best'])), 2);
        $page = fn (CompanyMember $member) => Livewire::actingAs($member->user)->withQueryParams(['tab' => 'leaderboard'])->test('pages::levels');

        $page($this->ann)->assertDontSee(['Ben Best', 'Leaderboard'])->call('showToStaff', true)->assertForbidden();
        $this->assertFalse($this->company->refresh()->shows_leaderboard);

        $page($admin)->assertSee(['Ben Best', 'Only Practice Admins see this now'])->call('showToStaff', true)->assertSee('Hide from staff')->assertDontSee('Only Practice Admins see this now');
        $page($this->ann)->assertSee(['Ben Best', '(you)'])->assertDontSee('Hide from staff');

        $page($admin)->call('showToStaff', false);
        $page($this->ann)->assertDontSee('Ben Best');
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'company.leaderboard_turned')->where('company_id', $this->company->id)->count());
    }

    public function test_someone_below_the_best_ten_sees_their_own_place(): void
    {
        $this->company->forceFill(['shows_leaderboard' => true])->save();
        $this->finish($this->ann);
        foreach (range(1, 11) as $number) {
            $this->finish($this->member($this->company, user: User::factory()->create(['name' => "Colleague {$number}."])), $number + 1);
        }

        $this->actingAs($this->ann->user)->get(route('levels', ['tab' => 'leaderboard']))->assertSee(['Colleague 11.', 'Colleague 2.', 'Ann Able'])->assertDontSee('Colleague 1.');
    }
}
