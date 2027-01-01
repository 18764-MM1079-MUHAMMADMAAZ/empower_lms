<?php

namespace Tests\Feature;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Policies\Actions\AcceptPolicy;
use App\Modules\Policies\Actions\ManagePolicy;
use App\Modules\Quizzes\Actions\TakeQuiz;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class NewAchievementsTest extends TestCase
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

    /** @return array{Enrollment, list<Lesson>} */
    private function enroll(int $lessons = 1): array
    {
        $course = Course::factory()->create(['title' => 'Privacy']);
        $section = CourseSection::factory()->for($course)->create();

        return [
            Enrollment::factory()->for($this->ann, 'member')->for($course)->create(['enrolled_at' => now()->subDays(3)]),
            Lesson::factory()->count($lessons)->for($section, 'section')->sequence(fn ($sequence): array => ['position' => $sequence->index + 1])->create()->all(),
        ];
    }

    private function complete(Enrollment $enrollment, Lesson $lesson): void
    {
        app(RecordLesson::class)->complete($this->ann->user, $this->company, $enrollment->id, $lesson->id);
    }

    /** @return list<string> the titles of badges and levels, and then no longer */
    private function news(): array
    {
        $news = $this->ann->user->notifications()->whereIn('data->route', ['badges', 'levels'])->get();
        $this->ann->user->notifications()->delete();

        return $news->pluck('data.title')->sort()->values()->all();
    }

    public function test_someone_hears_once_about_new_badges_and_a_new_level(): void
    {
        [$enrollment, [$first, $second]] = $this->enroll(2);

        $this->complete($enrollment, $first);
        $notice = $this->ann->user->notifications()->sole();
        $this->assertSame(['New badge: Off to a Start', 'Every course begins with one lesson. You finished your first.'], [$notice->data['title'], $notice->data['message']]);
        $this->actingAs($this->ann->user);
        Livewire::test('notification-bell')->assertSee('New badge: Off to a Start')->call('openNotification', $notice->id)->assertRedirect(route('badges'));

        $this->news();
        $this->complete($enrollment, $first);
        $this->assertSame([], $this->news());

        // 2 lessons and a course: 120 points.
        $this->complete($enrollment, $second);
        $level = $this->ann->user->notifications()->where('data->route', 'levels')->sole();
        $this->assertSame('120 points so far, 30 more to level 3.', $level->data['message']);
        $this->assertSame('You earned: Course Complete, Graduate.', $this->ann->user->notifications()->where('data->route', 'badges')->sole()->data['message']);
        $this->assertSame(['2 new badges', 'You reached level 2'], $this->news());
    }

    public function test_what_was_done_before_is_no_news(): void
    {
        Enrollment::factory()->for($this->ann, 'member')->create(['status' => EnrollmentStatus::Completed, 'completed_at' => now()->subYear(), 'enrolled_at' => now()->subYears(2)]);
        [$enrollment, [$first]] = $this->enroll(2);

        $this->complete($enrollment, $first);

        $this->assertSame(['New badge: Off to a Start'], $this->news());
    }

    public function test_quizzes_and_policies_bring_news_too(): void
    {
        [$enrollment] = $this->enroll();
        $quiz = Quiz::factory()->create();
        $attempt = (new QuizAttempt)->forceFill(['enrollment_id' => $enrollment->id, 'quiz_id' => $quiz->id, 'number' => 1, 'pass_percent' => 80, 'started_at' => now(), 'answers' => [1 => [1]],
            'questions' => [['id' => 1, 'type' => 'single', 'text' => 'Why?', 'options' => [['id' => 1, 'text' => 'So', 'correct' => true]]]]]);
        $attempt->save();
        $quiz->lesson->delete();
        DB::transaction(fn () => app(TakeQuiz::class)->handIn($attempt, $enrollment->fresh(), $quiz->fresh(['lesson'])));
        $this->assertSame(['2 new badges'], $this->news());

        $admin = $this->platformAdmin();
        $policy = app(ManagePolicy::class)->create(null, 'Phone policy', $admin);
        app(ManagePolicy::class)->save($policy, 'Phone policy', 'No phones.', null, $admin);
        app(ManagePolicy::class)->publish($policy, true, $admin);
        app(AcceptPolicy::class)->handle($this->ann->user, $this->company, $policy->id, 1);
        $this->assertSame(['New badge: Well Read'], $this->news());
    }

    public function test_a_result_that_was_not_saved_brings_no_news_and_the_next_one_does(): void
    {
        [$enrollment, [$lesson]] = $this->enroll(2);

        $this->assertThrows(fn () => DB::transaction(function () use ($enrollment, $lesson): void {
            app(RecordLesson::class)->save($enrollment->fresh(), $lesson, true);
            throw new RuntimeException('Something else went wrong.');
        }), RuntimeException::class);
        $this->assertSame([], $this->news());

        $this->complete($enrollment, $lesson);
        $this->assertSame(['New badge: Off to a Start'], $this->news());
    }

    public function test_trouble_with_the_news_does_not_touch_the_result(): void
    {
        Exceptions::fake();
        [$enrollment, [$lesson]] = $this->enroll(2);
        DB::listen(function ($query): void {
            if (str_starts_with($query->sql, 'insert into `notifications`')) {
                throw new RuntimeException('No bell today.');
            }
        });

        $this->complete($enrollment, $lesson);

        $this->assertNotNull(LessonProgress::query()->sole()->completed_at);
        Exceptions::assertReported(RuntimeException::class);
    }
}
