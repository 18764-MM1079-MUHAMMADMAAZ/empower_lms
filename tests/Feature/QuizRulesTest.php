<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Quizzes\Actions\AllowExtraAttempt;
use App\Modules\Quizzes\Actions\ChangeQuizSettings;
use App\Modules\Quizzes\Enums\LeaveKind;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Models\QuizLeave;
use App\Modules\Quizzes\Models\QuizSetting;
use App\Modules\Quizzes\Services\QuizWriter;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Services\ReportBuilder;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

/** The rules that make it harder to take a quiz with help. */
class QuizRulesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $ann;

    private Lesson $lesson;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->freezeSecond();
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $course = Course::factory()->for($this->company, 'owner')->create();
        $this->lesson = Lesson::factory()->for(CourseSection::factory()->for($course), 'section')->create(['title' => 'Final test', 'type' => LessonType::Quiz, 'body' => null]);
        $this->enrollment = Enrollment::factory()->for($this->ann, 'member')->for($course)->create();
        $this->actingAs($this->ann->user);
    }

    /** Three questions, always with "Yes" as the right answer and the first option. */
    private function quiz(array $rules = []): Quiz
    {
        $quiz = Quiz::factory()->for($this->lesson)->state($rules);

        foreach (['First?', 'Second?', 'Third?'] as $question) {
            $quiz = $quiz->question($question, ['Yes', 'No'], ['Yes']);
        }

        return $quiz->create();
    }

    private function page(): Testable
    {
        return Livewire::test('take-quiz', ['enrollmentId' => $this->enrollment->id, 'lessonId' => $this->lesson->id]);
    }

    public function test_a_quiz_warns_records_and_shows_the_name_unless_told_otherwise(): void
    {
        $quiz = $this->quiz()->fresh();
        $this->assertSame([true, true, null, true, false, false, false, false, null], [$quiz->watch_leaving, $quiz->show_name, $quiz->max_leaves, $quiz->full_screen, $quiz->no_going_back, $quiz->one_device, $quiz->needs_statement, $quiz->new_questions_first, $quiz->retry_wait_hours]);

        $this->page()->assertSee('Your practice can see how often')->call('start')->assertSee('Ann Lee ·')->assertSeeHtml('quizGuard(');
    }

    public function test_leaving_is_recorded_once_with_its_time(): void
    {
        $this->quiz();
        $page = $this->page()->call('start')->call('left', 'tab')->assertSee('You have left once.');
        // The end of full screen or the window's focus often follows at once.
        $page->call('left', 'window')->assertSee('You have left once.');
        $this->travel(90)->seconds();
        $page->call('returned')->call('left', 'nonsense')->call('returned')->assertSee('You have left 2 times.')->assertSee('First?');

        $leaves = QuizLeave::query()->orderBy('id')->get();
        $this->assertSame([LeaveKind::Tab, LeaveKind::Window], $leaves->pluck('kind')->all());
        $this->assertEquals(90, $leaves[0]->left_at->diffInSeconds($leaves[0]->returned_at));
        $this->assertTrue(QuizAttempt::query()->sole()->isOpen());
    }

    public function test_opening_the_page_again_counts_as_leaving(): void
    {
        $this->quiz();
        $this->page()->call('start')->call('resumed');
        $this->assertDatabaseEmpty('quiz_leaves');

        $page = $this->page()->call('resumed')->call('resumed')->assertSee('You have left once.');
        $this->assertSame(LeaveKind::Page, QuizLeave::query()->sole()->kind);

        // A tab that was closed is one time, not two.
        $page->call('left', 'tab');
        $this->page()->call('resumed')->assertSee('You have left 2 times.');
        $this->assertDatabaseMissing('quiz_leaves', ['returned_at' => null]);
    }

    public function test_after_the_allowed_number_the_quiz_is_handed_in(): void
    {
        $this->quiz(['max_leaves' => 2]);
        $page = $this->page()->assertSee('If you leave twice')->call('start')->set('answers.1', '1')->call('left', 'tab')->assertSee(['Warning 1 of 2', 'At 2, the quiz is handed in'])->call('returned')
            ->call('left', 'tab')->assertDispatched('quiz-handed-in')->assertSee(['Not passed yet', '33%', 'you left the quiz too often']);

        $attempt = QuizAttempt::query()->sole();
        $this->assertSame([true, 1], [$attempt->ended_by_leaving, $attempt->correct]);
        $this->assertDatabaseMissing('quiz_leaves', ['returned_at' => null]);
        // Signals that arrive late change nothing.
        $page->call('left', 'tab')->call('returned')->assertHasNoErrors();
        $this->assertDatabaseCount('quiz_leaves', 2);
    }

    public function test_nothing_is_recorded_when_nobody_watches(): void
    {
        $this->quiz(['watch_leaving' => false, 'show_name' => false]);
        $this->page()->assertDontSee('Your practice can see')->call('start')->assertDontSee('Ann Lee ·')->call('left', 'tab')->call('returned');
        $this->page()->call('resumed');
        $this->assertDatabaseEmpty('quiz_leaves');
    }

    public function test_new_and_imported_quizzes_are_taken_in_full_screen_unless_it_is_turned_off(): void
    {
        $writer = app(QuizWriter::class);
        $this->assertTrue($writer->form(null)['full_screen']);
        $form = $writer->form($this->quiz());
        $this->assertTrue($writer->check(array_diff_key($form, ['full_screen' => true]))['settings']['full_screen']);
        $this->assertFalse($writer->check(['full_screen' => false] + $form)['settings']['full_screen']);
        $this->page()->assertSee('minimizing it counts as leaving')->call('start')->assertSee('Keep the quiz in full screen');
    }

    public function test_leaving_full_screen_counts_also_without_watching_tabs(): void
    {
        $this->quiz(['watch_leaving' => false, 'full_screen' => true]);
        $this->page()->assertSee('opens in full screen')->call('start')->assertSee('This quiz is taken in full screen')->call('left', 'tab')->call('left', 'full_screen');
        $this->assertSame(LeaveKind::FullScreen, QuizLeave::query()->sole()->kind);
    }

    public function test_without_going_back_an_earlier_answer_is_closed(): void
    {
        $this->quiz(['no_going_back' => true]);
        $page = $this->page()->assertSee('You cannot go back')->call('start')->assertSee('Go on without an answer')->assertDontSee('Previous question')
            ->set('answers.1', '2')->call('next')->assertSee('Second?');

        foreach ([['previous'], ['goTo', 1], ['goTo', 3], ['answerSkipped'], ['overview']] as $action) {
            $page->call(...$action)->assertSee('Second?')->assertDontSee(['First?', 'Third?']);
        }

        // Only the question at hand takes an answer, whatever the browser sends.
        $page->set('answers', [1 => '1', 2 => '1', 3 => '1']);
        $this->assertSame([1 => [2], 2 => [1]], QuizAttempt::query()->sole()->answers);

        // Coming back goes on at the same place.
        $this->page()->assertSee('Second?')->call('next')->assertSee('Third?')->call('next')->assertSee('Hand in anyway')->assertDontSee('Answer skipped')->call('handIn')->assertSee('33%');
    }

    public function test_a_quiz_goes_on_on_one_device_only(): void
    {
        $this->quiz(['one_device' => true]);
        $first = $this->page()->call('start')->set('answers.1', '1');
        $device = session('quiz_device');
        $this->assertStringNotContainsString($device, $first->html().json_encode($first->snapshot));

        session()->put('quiz_device', 'another');
        $second = $this->page()->assertSee('open on another device')->assertDontSee('First?')->call('handIn')->assertHasErrors('quiz')
            ->call('takeOver')->assertHasNoErrors()->assertSee('Second?');
        $this->assertSame(LeaveKind::Device, QuizLeave::query()->sole()->kind);

        session()->put('quiz_device', $device);
        $first->set('answers.2', '1')->assertHasErrors('quiz')->assertSee('open on another device')->call('left', 'tab')->call('next')->assertHasErrors('quiz');
        $this->assertSame([1 => [1], 2 => [], 3 => []], QuizAttempt::query()->sole()->answers + [2 => [], 3 => []]);
        $this->assertDatabaseCount('quiz_leaves', 1);
        $this->assertNotNull($second);
    }

    public function test_the_promise_comes_before_the_start(): void
    {
        $this->quiz(['needs_statement' => true]);
        $page = $this->page()->assertSee('I will answer this quiz on my own')->call('start')->assertHasErrors('hasPromised');
        $this->assertDatabaseEmpty('quiz_attempts');

        $page->set('hasPromised', true)->call('start')->assertHasNoErrors()->assertSee('First?');
        $this->assertNotNull(QuizAttempt::query()->sole()->statement_accepted_at);
        // Each attempt asks again.
        $page->call('handIn')->call('start')->assertHasErrors('hasPromised');
    }

    public function test_the_next_attempt_has_to_wait_unless_the_practice_allows_it(): void
    {
        $quiz = $this->quiz(['retry_wait_hours' => 24, 'max_attempts' => 1]);
        $this->page()->call('start')->call('handIn');
        $quiz->forceFill(['max_attempts' => 5])->save();
        $this->page()->assertSee('You can try again')->assertDontSee('Try again')->call('start')->assertHasErrors('quiz');

        $this->travel(25)->hours();
        $this->page()->call('start')->assertHasNoErrors()->call('handIn')->assertSee('You can try again');

        $quiz->forceFill(['max_attempts' => 2])->save();
        app(AllowExtraAttempt::class)->handle($this->enrollment, $quiz, $this->member($this->company, AccessRole::CompanyAdmin)->user);
        $this->page()->call('start')->assertHasNoErrors()->assertSee('First?');
        $this->assertDatabaseCount('quiz_attempts', 3);
    }

    public function test_the_next_attempt_has_other_questions(): void
    {
        $this->quiz(['questions_per_attempt' => 1, 'new_questions_first' => true, 'pass_percent' => 100]);

        for ($round = 0; $round < 6; $round++) {
            $this->page()->call('start')->call('handIn');
        }

        $seen = QuizAttempt::query()->orderBy('number')->get()->map(fn (QuizAttempt $attempt): string => $attempt->questions[0]['text']);
        $this->assertCount(3, $seen->take(3)->unique());
        $this->assertCount(3, $seen->skip(3)->unique());
    }

    public function test_a_change_does_not_reach_an_attempt_that_has_begun(): void
    {
        $quiz = $this->quiz();
        $this->page()->call('start');
        $quiz->forceFill(['max_leaves' => 1, 'no_going_back' => true])->save();

        $this->page()->call('left', 'tab')->call('returned')->call('next')->call('previous')->assertSee('First?');
        $this->assertTrue(QuizAttempt::query()->sole()->isOpen());
    }

    public function test_an_attempt_from_before_the_rules_goes_on(): void
    {
        $this->quiz();
        $this->page()->call('start');
        QuizAttempt::query()->update(['rules' => null]);

        $this->page()->call('left', 'tab')->call('resumed')->set('answers.1', '1')->call('next')->assertHasNoErrors()->assertSee('Second?');
        $this->assertDatabaseEmpty('quiz_leaves');
    }

    public function test_the_practice_sees_who_left_and_for_how_long(): void
    {
        $this->quiz(['max_leaves' => 2]);
        $page = $this->page()->call('start')->call('left', 'tab');
        $this->travel(130)->seconds();
        $page->call('returned')->call('left', 'window');
        $admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;

        Livewire::actingAs($admin)->test('member-training', ['memberId' => $this->ann->id])->assertSee(['Left the quiz 2 times', 'away for 2m 10s', 'handed in because of that']);

        $reports = app(ReportBuilder::class);
        $row = $reports->row(ReportKind::QuizResults, $reports->query(ReportKind::QuizResults, $admin, $this->company->id, ReportFilters::of([]))->first(), $reports->columns(ReportKind::QuizResults, false));
        $this->assertSame([2, '00:02:10'], [$row['leaves'], $row['away']]);
    }

    public function test_an_editor_sets_the_rules(): void
    {
        $admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->quiz();
        Livewire::actingAs($admin)->test('course-content', ['companyId' => $this->company->id, 'courseId' => $this->enrollment->course_id])
            ->call('editLesson', $this->lesson->id)->assertSee('Taking the quiz without help')->assertSet('quiz.watch_leaving', true)
            ->set(['quiz.max_leaves' => '0'])->call('saveLesson')->assertHasErrors('quiz.max_leaves')
            ->set(['quiz.max_leaves' => '3', 'quiz.one_device' => true, 'quiz.show_name' => false, 'quiz.retry_wait_hours' => '24'])->call('saveLesson')->assertHasNoErrors()
            ->call('editLesson', $this->lesson->id)->assertSet('quiz.max_leaves', '3')->assertSet('quiz.one_device', true)->assertSet('quiz.show_name', false)->assertSet('quiz.retry_wait_hours', '24');
    }

    /** @param  array<string, mixed>  $change */
    #[DataProvider('badRules')]
    public function test_bad_rules_are_refused(array $change): void
    {
        $this->expectException(ValidationException::class);
        app(QuizWriter::class)->check($change + app(QuizWriter::class)->form($this->quiz()));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badRules(): array
    {
        return ['switch' => [['full_screen' => 'maybe']], 'times' => [['max_leaves' => '101']], 'hours' => [['retry_wait_hours' => '-1']]];
    }

    public function test_a_super_admin_sets_the_limit_for_all_quizzes(): void
    {
        [$quiz, $own, $unwatched] = [$this->quiz(), Quiz::factory()->create(['max_leaves' => 3]), Quiz::factory()->create(['watch_leaving' => false, 'full_screen' => false])];
        $this->page()->call('start');
        $limits = fn (): array => [$quiz->fresh()->max_leaves, $own->fresh()->max_leaves, $unwatched->fresh()->max_leaves];
        $page = Livewire::actingAs($this->platformAdmin())->test('pages::platform.courses')->assertSet('maxLeaves', '5');

        foreach (['0', '101', 'many'] as $bad) {
            $page->set('maxLeaves', $bad)->call('saveQuizRules')->assertHasErrors('maxLeaves');
        }
        $this->assertSame([null, 3, null], $limits());

        $page->set('maxLeaves', '4')->call('saveQuizRules')->assertHasNoErrors()->assertSee('handed in after leaving 4 times')->call('saveQuizRules');
        $this->assertSame([4, 4, null], $limits());
        $this->assertNull(QuizAttempt::query()->sole()->rule('max_leaves'));
        $this->assertDatabaseCount('quiz_settings', 1);
        $this->assertSame(1, QuizSetting::query()->toBase()->from('audit_logs')->where('action', 'quiz_settings.changed')->count());

        $page->set('maxLeaves', '')->call('saveQuizRules')->assertSee('only gives a warning');
        $this->assertSame([null, null, null], $limits());
    }

    public function test_only_super_admins_set_the_limit_for_all_quizzes(): void
    {
        $page = Livewire::actingAs($this->platformAdmin())->test('pages::platform.courses');
        $this->actingAs($this->member($this->company, AccessRole::CompanyAdmin)->user);
        $page->set('maxLeaves', '1')->assertNotFound();

        $this->expectException(AuthorizationException::class);
        app(ChangeQuizSettings::class)->handle('1', auth()->user());
    }

    public function test_new_and_imported_quizzes_start_with_the_limit_of_all(): void
    {
        $writer = app(QuizWriter::class);
        $imported = ['pass_percent' => '80', 'questions' => [['type' => 'true_false', 'text' => 'New?', 'one' => '0']]];
        $this->assertSame(['5', 5], [$writer->form(null)['max_leaves'], $writer->check($imported)['settings']['max_leaves']]);

        app(ChangeQuizSettings::class)->handle('7', $this->platformAdmin());
        $this->assertSame(['7', 7], [$writer->form(null)['max_leaves'], $writer->check($imported)['settings']['max_leaves']]);
        // An editor can still choose to only warn.
        $this->assertNull($writer->check(['max_leaves' => ''] + $imported)['settings']['max_leaves']);
    }

    public function test_a_limit_without_watching_is_not_kept(): void
    {
        $writer = app(QuizWriter::class);
        $this->assertNull($writer->check(['watch_leaving' => false, 'full_screen' => false, 'max_leaves' => '2'] + $writer->form($this->quiz()))['settings']['max_leaves']);
    }
}
