<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Badges\Enums\Badge;
use App\Modules\Badges\Services\EarnedBadges;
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
use App\Modules\Policies\Actions\AcceptPolicy;
use App\Modules\Policies\Actions\ManagePolicy;
use App\Modules\Quizzes\Models\Quiz;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class BadgeTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $ann;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->ann = $this->member($this->company);
    }

    /** @return list<string> */
    private function badges(?User $user = null): array
    {
        $badges = array_keys(app(EarnedBadges::class)->of($user ?? $this->ann->user));
        sort($badges);

        return $badges;
    }

    /** @param  array<string, mixed>  $values */
    private function finished(array $values = [], ?CompanyMember $member = null, ?Course $course = null): Enrollment
    {
        return Enrollment::factory()->for($member ?? $this->ann, 'member')->for($course ?? Course::factory()->create())
            ->create(['status' => EnrollmentStatus::Completed, 'enrolled_at' => '2026-03-01 15:00:00', 'completed_at' => '2026-03-10 15:00:00', ...$values]);
    }

    public function test_finishing_a_course_gives_its_badges_at_once_and_only_to_that_person(): void
    {
        $this->actingAs($this->ann->user)->get(route('badges'))->assertOk()->assertSee(['Finish your first lesson to earn your first badge.', 'Still to earn'])->assertDontSee('Earned');

        $course = Course::factory()->create();
        $lesson = Lesson::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->for($course)->create(['enrolled_at' => now()]);
        app(RecordLesson::class)->complete($this->ann->user, $this->company, $enrollment->id, $lesson->id);

        $this->assertSame(['first-course', 'first-lesson', 'graduate', 'same-day'], $this->badges());
        $this->get(route('badges'))->assertSee(['You have earned 4 of 10 badges.', 'Graduate', 'Earned '.now()->local()->format('M j, Y'), 'Score 100% in a quiz.'])->assertDontSee('Finish your first lesson.');
        $this->assertSame([], $this->badges($this->member($this->company)->user));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $badges
     */
    #[DataProvider('courses')]
    public function test_how_a_course_was_finished(array $values, array $badges): void
    {
        $this->finished($values);

        $this->assertSame($badges, $this->badges());
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function courses(): array
    {
        return [
            'nine days later' => [[], ['first-course']],
            'a week early' => [['due_on' => '2026-03-17'], ['ahead-of-time', 'first-course']],
            'six days early' => [['due_on' => '2026-03-16'], ['first-course']],
            'the same day in the US, the next in UTC' => [['enrolled_at' => '2026-03-10 15:00:00', 'completed_at' => '2026-03-11 01:00:00'], ['first-course', 'same-day']],
            'two days in the US, one in UTC' => [['enrolled_at' => '2026-03-10 02:00:00', 'completed_at' => '2026-03-10 15:00:00'], ['first-course']],
            'taken again' => [['cycle' => 2], ['first-course', 'refreshed']],
            'not finished' => [['status' => EnrollmentStatus::Active, 'completed_at' => null, 'due_on' => '2027-01-01'], []],
        ];
    }

    public function test_five_different_courses_count_across_practices(): void
    {
        $course = Course::factory()->create();
        $this->finished(course: $course);
        $this->finished(['cycle' => 2], course: $course);
        $elsewhere = $this->member(Company::factory()->create(), user: $this->ann->user);
        foreach (range(1, 3) as $day) {
            $this->finished(['completed_at' => "2026-04-0{$day} 15:00:00"], $elsewhere);
        }
        $this->assertNotContains(Badge::HighFive->value, $this->badges());

        $this->finished(['completed_at' => '2026-05-05 15:00:00'], $elsewhere);
        $earned = app(EarnedBadges::class)->of($this->ann->user);
        $this->assertSame('2026-05-05', $earned[Badge::HighFive->value]->toDateString());
        $this->assertSame(Badge::HighFive->value, array_key_first($earned));
    }

    public function test_quizzes_and_policies(): void
    {
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->for(Course::factory())->create();
        $quiz = Quiz::factory()->create();
        $attempt = fn (int $number, ?int $score, bool $passed) => DB::table('quiz_attempts')->insert(['enrollment_id' => $enrollment->id, 'quiz_id' => $quiz->id, 'number' => $number, 'pass_percent' => 80, 'questions' => '[]', 'answers' => '[]',
            'started_at' => now(), 'submitted_at' => now(), 'score_percent' => $score, 'passed' => $passed]);

        $attempt(1, 50, false);
        $attempt(2, 90, true);
        $this->assertSame([], $this->badges());
        $attempt(3, 100, true);
        $this->assertSame(['full-marks'], $this->badges());
        DB::table('quiz_attempts')->where('number', 1)->update(['score_percent' => 90, 'passed' => true]);
        $this->assertSame(['first-try', 'full-marks'], $this->badges());

        $admin = $this->platformAdmin();
        $policy = app(ManagePolicy::class)->create(null, 'Phone policy', $admin);
        app(ManagePolicy::class)->save($policy, 'Phone policy', 'No phones.', null, $admin);
        app(ManagePolicy::class)->publish($policy, true, $admin);
        app(AcceptPolicy::class)->handle($this->ann->user, $this->company, $policy->id, 1);
        $this->assertSame(['first-try', 'full-marks', 'well-read'], $this->badges());
    }

    public function test_badges_stay_after_access_has_ended(): void
    {
        $this->get(route('badges'))->assertRedirect(route('login'));
        $this->finished();
        app(SuspendMembership::class)->handle($this->ann, SuspensionReason::RemovedByCompany);

        $this->actingAs($this->ann->user)->get(route('badges'))->assertOk()->assertSee(['Course Complete', 'Earned Mar 10, 2026']);
    }
}
