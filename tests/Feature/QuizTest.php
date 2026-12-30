<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Quizzes\Actions\AllowExtraAttempt;
use App\Modules\Quizzes\Actions\TakeQuiz;
use App\Modules\Quizzes\Enums\QuestionType;
use App\Modules\Quizzes\Jobs\CloseOverdueAttempts;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Services\QuizWriter;
use App\Modules\Roles\Enums\AccessRole;
use Database\Factories\QuizFactory;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class QuizTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $ann;

    private Course $course;

    private Lesson $lesson;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $this->course = Course::factory()->for($this->company, 'owner')->create(['title' => 'Privacy']);
        $this->lesson = Lesson::factory()->for(CourseSection::factory()->for($this->course), 'section')->create(['title' => 'Final test', 'type' => LessonType::Quiz, 'body' => null]);
        $this->enrollment = Enrollment::factory()->for($this->ann, 'member')->for($this->course)->create();
        $this->actingAs($this->ann->user);
    }

    /** Three questions: one right answer, several, and true or false. */
    private function quiz(array $settings = []): Quiz
    {
        /** @var QuizFactory $quiz */
        $quiz = Quiz::factory()->for($this->lesson)->state($settings);

        return $quiz->question('Colour of the sky?', ['Red', 'Blue', 'Green'], ['Blue'])
            ->question('Which are even?', ['One', 'Two', 'Four'], ['Two', 'Four'], QuestionType::Multiple)
            ->question('Water is wet.', ['True', 'False'], ['True'], QuestionType::TrueFalse)->create();
    }

    private function page(): Testable
    {
        return Livewire::test('take-quiz', ['enrollmentId' => $this->enrollment->id, 'lessonId' => $this->lesson->id]);
    }

    public function test_a_learner_passes_a_quiz_and_with_it_the_course(): void
    {
        $this->quiz();
        $this->get(route('training.lesson', [$this->enrollment, $this->lesson]))->assertOk()->assertSee('Start the quiz')->assertSeeInOrder(['Questions', '3', 'Time', 'No limit', 'Needed to pass', '80%'])->assertDontSee('Mark as done');

        $this->page()->call('start')->assertSee('Colour of the sky?')->set('answers.1', '2')->set('answers.2', ['2', '3'])->set('answers.3', '1')
            ->call('handIn')->assertDispatched('quiz-handed-in')->assertDispatched('course-passed')->assertSee('You passed this quiz')->assertSee('100%');

        $attempt = QuizAttempt::query()->sole();
        $this->assertSame([1, 3, 100, true], [$attempt->number, $attempt->correct, $attempt->score_percent, $attempt->passed]);
        $this->assertSame(EnrollmentStatus::Completed, $this->enrollment->fresh()->status);
        $this->page()->assertNotDispatched('course-passed')->assertDontSee('Try again')->call('start')->assertHasErrors('quiz');
    }

    public function test_confetti_needs_a_passed_quiz_and_a_completed_course(): void
    {
        $this->quiz();
        $this->page()->call('start')->call('handIn')->assertDispatched('quiz-handed-in')->assertNotDispatched('course-passed');

        // The quiz is passed, but another lesson is still open.
        Lesson::factory()->for(CourseSection::factory()->for($this->course), 'section')->create();
        $this->page()->call('start')->set('answers.1', '2')->set('answers.2', ['2', '3'])->set('answers.3', '1')
            ->call('handIn')->assertSee('You passed this quiz')->assertNotDispatched('course-passed');
    }

    public function test_questions_come_one_at_a_time_and_skipped_ones_at_the_end(): void
    {
        $this->quiz();
        $page = $this->page()->call('start')->assertSee(['Question 1 of 3', 'Colour of the sky?', 'Skip for now'])->assertDontSee(['Which are even?', 'Hand in'])
            ->set('answers.1', '1')->assertSee('Next question')->assertDontSee(['Skip for now', 'Right', 'Wrong'])
            ->call('next')->assertSee('Which are even?')->assertDontSee('Colour of the sky?')
            ->call('next')->assertSee('Water is wet.')->set('answers.3', '1')->assertSee('Continue')
            ->call('next')->assertSee(['1 question has no answer yet', 'Answer skipped questions', 'Hand in anyway'])->assertDontSee(['Right', 'Wrong', '%)']);

        // Only the skipped one comes again, and then the overview.
        $page->call('answerSkipped')->assertSee('Which are even?')->set('answers.2', ['2', '3'])->call('next')->assertSee('You have answered every question');

        // An answer can be changed until the end.
        $page->call('goTo', 1)->assertSee('Colour of the sky?')->set('answers.1', '2')->call('next')->assertSee('You have answered every question');
        $this->assertTrue(QuizAttempt::query()->sole()->isOpen());
        $page->call('handIn')->assertSee(['You passed this quiz', '100%']);
    }

    public function test_questions_cannot_be_selected_copied_or_printed(): void
    {
        $this->quiz();

        $this->page()->assertSee('cannot be copied or printed')->call('start')->assertSeeHtml(['select-none', 'x-on:copy.prevent', 'x-on:contextmenu.prevent', 'print:hidden']);
    }

    public function test_someone_who_comes_back_goes_on_where_an_answer_is_missing(): void
    {
        $this->quiz();
        $this->page()->call('start')->call('next')->set('answers.2', ['2']);

        $this->page()->assertSee('Colour of the sky?')->call('next')->assertSee('Water is wet.')->call('previous')->assertSee('Which are even?')
            ->call('goTo', 99)->assertSee('2 questions have no answer yet')->call('goTo', -5)->assertSee('Question 1 of 3');
    }

    public function test_the_right_answers_never_reach_the_browser(): void
    {
        $this->quiz();
        $page = $this->page()->call('start');
        $sent = $page->html().json_encode($page->snapshot).json_encode($page->effects);
        $this->assertStringContainsString('Blue', $sent);
        $this->assertStringNotContainsString('correct', $sent);
        $this->assertStringNotContainsString('"questions"', json_encode($page->snapshot));

        $page->set('answers.1', '1')->call('handIn')->assertSee('Not passed yet')->assertDontSee(['Colour of the sky?', 'Wrong', 'Your last answers', 'correct']);
        $attempt = QuizAttempt::query()->sole();
        $this->assertArrayNotHasKey('questions', $attempt->toArray());
        $this->assertStringNotContainsString('correct', json_encode($attempt->questionsShown()));
    }

    /** @param  array<int, mixed>  $answers */
    #[DataProvider('answers')]
    public function test_only_exactly_the_right_options_count(array $answers, int $correct): void
    {
        $this->quiz();
        $page = $this->page()->call('start');

        $page->set('answers', $answers)->call('handIn')->assertHasNoErrors();
        $attempt = QuizAttempt::query()->sole();
        $this->assertEmpty(array_diff(array_merge([], ...array_values($attempt->answers)), [1, 2, 3]));
        $this->assertSame([$correct, intdiv($correct * 100, 3), false], [$attempt->correct, $attempt->score_percent, $attempt->passed]);
        $this->assertSame(EnrollmentStatus::Active, $this->enrollment->fresh()->status);
    }

    /** @return array<string, array{array<int|string, mixed>, int}> */
    public static function answers(): array
    {
        return [
            'nothing' => [[], 0],
            'some of several' => [[1 => '2', 2 => ['2'], 3 => '1'], 2],
            'too many of several' => [[1 => '2', 2 => ['1', '2', '3']], 1],
            'everything of a single one' => [[1 => ['1', '2', '3'], 3 => ['1', '2']], 0],
            'unknown questions and options' => [[1 => '99', 7 => '1', 'x' => ['correct' => true], 3 => 'yes'], 0],
            'a score' => [['score_percent' => 100, 'passed' => true], 0],
        ];
    }

    public function test_the_score_is_not_rounded_up(): void
    {
        $this->quiz(['pass_percent' => 67]);
        $this->page()->call('start')->set('answers', [1 => '2', 3 => '1'])->call('handIn')->assertSee('66%')->assertSee('Not passed yet');
        QuizAttempt::query()->update(['pass_percent' => 66]);
        Quiz::query()->update(['pass_percent' => 66]);
        $this->page()->call('start')->set('answers', [1 => '2', 3 => '1'])->call('handIn')->assertSee('You passed this quiz');
    }

    public function test_attempts_run_out_until_a_manager_allows_another(): void
    {
        $quiz = $this->quiz(['max_attempts' => 2]);
        $this->page()->assertSee('Attempts left')->assertViewHas('left', 2)->call('start')->call('handIn')->assertSee('Attempts left')->assertViewHas('left', 1)->call('start')->call('handIn')->assertSee('You have no attempts left')->assertDontSee('Try again')->call('start')->assertHasErrors('quiz');
        $this->assertDatabaseCount('quiz_attempts', 2);

        $manager = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $training = Livewire::actingAs($manager)->test('member-training', ['memberId' => $this->ann->id])->assertSee('Final test: not passed, best 0%, 2 attempts')->assertSee('Allow another attempt');
        $training->call('allowAttempt', $this->enrollment->id, $quiz->id)->assertHasNoErrors()->assertDontSee('Allow another attempt');
        $training->call('allowAttempt', $this->enrollment->id, $quiz->id)->assertHasErrors('enrollment');
        $this->assertDatabaseHas('audit_logs', ['action' => 'quiz.attempt_allowed', 'actor_id' => $manager->id]);

        $this->actingAs($this->ann->user);
        $this->page()->assertSee('Attempts left')->assertViewHas('left', 1)->call('start')->assertSee('Colour of the sky?');
    }

    public function test_only_a_manager_of_the_practice_allows_another_attempt(): void
    {
        $quiz = $this->quiz(['max_attempts' => 1]);
        $this->page()->call('start')->call('handIn');
        $own = $this->member($this->company, AccessRole::CompanyAdmin);
        $elsewhere = Enrollment::factory()->for($this->ann, 'member')->create();
        QuizAttempt::query()->sole()->replicate(['is_open'])->forceFill(['enrollment_id' => $elsewhere->id])->save();
        $ownEnrollment = Enrollment::factory()->for($own, 'member')->for($this->course)->create();

        foreach ([[$this->ann->user, $this->enrollment], [$this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user, $this->enrollment], [$own->user, $ownEnrollment]] as [$by, $enrollment]) {
            try {
                app(AllowExtraAttempt::class)->handle($enrollment, $quiz, $by);
                $this->fail('It was allowed.');
            } catch (AuthorizationException) {
                $this->assertDatabaseCount('quiz_extra_attempts', 0);
            }
        }

        // An enrollment in another course has nothing to do with this quiz.
        $this->expectException(ValidationException::class);
        app(AllowExtraAttempt::class)->handle($elsewhere, $quiz, $own->user);
    }

    public function test_answers_after_the_time_limit_do_not_count(): void
    {
        $this->quiz(['time_limit_minutes' => 10, 'pass_percent' => 50]);
        $this->freezeSecond();
        $page = $this->page()->call('start')->assertSee('Time left')->set('answers.1', '2');
        $this->travel(12)->minutes();

        $page->set('answers.2', ['2', '3'])->assertSee('Your last result: 33%');
        $attempt = QuizAttempt::query()->sole();
        $this->assertSame([1, false], [$attempt->correct, $attempt->passed]);
        $this->assertEquals($attempt->expires_at, $attempt->submitted_at);
        $page->call('handIn')->assertHasErrors('quiz');

        // Coming back late does not go on with the old attempt.
        $page->call('start')->set('answers.1', '2');
        $this->travel(12)->minutes();
        $this->page()->call('start')->assertSee('Your last result: 33%')->assertSet('answers', []);
        $this->assertDatabaseCount('quiz_attempts', 2);
    }

    public function test_an_attempt_goes_on_after_the_page_was_closed(): void
    {
        $quiz = $this->quiz(['time_limit_minutes' => 10]);
        $this->freezeSecond();
        $this->page()->call('start')->set('answers.1', '2')->set('answers.2', ['3']);
        $this->travel(4)->minutes();

        // A change to the quiz does not reach an attempt that has begun.
        app(QuizWriter::class)->save($this->lesson, app(QuizWriter::class)->check(['questions' => [['type' => 'true_false', 'text' => 'New?', 'one' => '0']]] + app(QuizWriter::class)->form($quiz)));
        $this->page()->assertSet('answers', [1 => '2', 2 => ['3'], 3 => ''])->assertSee('Water is wet.')->assertDontSee('New?')->assertSee('* 1000, left: 360', false)
            ->call('start')->assertSet('answers.1', '2');
        $this->assertDatabaseCount('quiz_attempts', 1);
        $this->page()->call('handIn')->assertSee('33%')->call('start')->assertSee('New?');
    }

    public function test_abandoned_attempts_are_scored_when_their_time_is_over(): void
    {
        $this->quiz(['time_limit_minutes' => 10, 'pass_percent' => 30]);
        $this->page()->call('start')->set('answers.1', '2');
        dispatch_sync(new CloseOverdueAttempts);
        $this->assertTrue(QuizAttempt::query()->sole()->isOpen());

        $this->travel(11)->minutes();
        dispatch_sync(new CloseOverdueAttempts);
        $this->assertTrue(QuizAttempt::query()->sole()->passed);
        $this->assertSame(EnrollmentStatus::Completed, $this->enrollment->fresh()->status);
    }

    public function test_questions_are_drawn_and_mixed(): void
    {
        $this->quiz(['questions_per_attempt' => 2, 'shuffle' => true]);
        $seen = $orders = [];

        for ($i = 0; $i < 25; $i++) {
            $this->page()->call('start')->call('handIn');
        }

        foreach (QuizAttempt::query()->get() as $attempt) {
            $this->assertSame([1, 2], array_column($attempt->questions, 'id'));
            array_push($seen, ...array_column($attempt->questions, 'text'));

            foreach ($attempt->questions as $question) {
                $orders[$question['text']][implode(',', array_column($question['options'], 'text'))] = true;
                $this->assertSame(range(1, count($question['options'])), array_column($question['options'], 'id'));
            }
        }

        $this->assertCount(3, array_unique($seen));
        $this->assertGreaterThan(1, count($orders['Colour of the sky?']));
        $this->assertSame(['True,False' => true], $orders['Water is wet.']);
    }

    public function test_a_quiz_needs_an_open_course(): void
    {
        $this->quiz();
        $page = $this->page()->call('start');
        $this->enrollment->forceFill(['status' => EnrollmentStatus::Suspended])->save();

        $page->call('handIn')->assertHasErrors('lesson')->assertDontSee('Colour of the sky?');
        $this->page()->assertDontSee('Start the quiz')->call('start')->assertHasErrors('lesson');
        $this->assertTrue(QuizAttempt::query()->sole()->isOpen());
    }

    public function test_another_person_cannot_reach_an_attempt(): void
    {
        $this->quiz();
        $this->page()->call('start');
        $colleague = $this->member($this->company)->user;

        $this->actingAs($colleague);
        $this->page()->assertNotFound();
        $other = Enrollment::factory()->for(CompanyMember::query()->where('user_id', $colleague->id)->sole(), 'member')->create();
        Livewire::test('take-quiz', ['enrollmentId' => $other->id, 'lessonId' => $this->lesson->id])->assertNotFound();

        $this->expectException(ModelNotFoundException::class);
        app(TakeQuiz::class)->start($colleague, $this->company, $other->id, $this->lesson->id);
    }

    public function test_a_quiz_cannot_be_marked_as_done(): void
    {
        $this->quiz();
        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $this->lesson])->call('done')->assertHasErrors('lesson');
        $this->assertSame(EnrollmentStatus::Active, $this->enrollment->fresh()->status);
    }

    public function test_the_database_refuses_a_second_open_attempt(): void
    {
        $this->quiz();
        $this->page()->call('start');
        $row = (array) DB::table('quiz_attempts')->first();
        unset($row['id'], $row['is_open']);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('quiz_attempts')->insert(['number' => 2] + $row);
    }

    public function test_an_editor_builds_a_quiz(): void
    {
        $admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $page = Livewire::actingAs($admin)->test('course-content', ['companyId' => $this->company->id, 'courseId' => $this->course->id])
            ->call('newLesson', $this->lesson->course_section_id)->set(['lessonTitle' => 'Check', 'type' => 'quiz'])->assertSee('Needed to pass')
            ->call('saveLesson')->assertHasErrors(['quiz.questions.0.text', 'quiz.questions.0.options.0'])
            ->set(['quiz.questions.0.text' => 'Capital of Texas?', 'quiz.questions.0.options' => ['Austin', 'Dallas']])
            ->call('saveLesson')->assertHasErrors('quiz.questions.0.text')->assertSee('Mark the right answer')
            ->call('addOption', 0)->set(['quiz.questions.0.options.2' => 'Houston', 'quiz.questions.0.one' => '2'])
            ->call('removeOption', 0, 1)->assertSet('quiz.questions.0.options', ['Austin', 'Houston'])->assertSet('quiz.questions.0.one', '1')
            ->call('addQuestion')->set(['quiz.questions.1.type' => 'true_false', 'quiz.questions.1.text' => 'Is it hot?', 'quiz.questions.1.one' => '0'])
            ->call('moveQuestion', 1, -1)->assertSet('quiz.questions.0.text', 'Is it hot?')
            ->set('quiz.questions_per_attempt', '3')->call('saveLesson')->assertHasErrors('quiz.questions_per_attempt')
            ->set(['quiz.questions_per_attempt' => '', 'quiz.max_attempts' => '3'])->call('saveLesson')->assertHasNoErrors()->assertSee('Check');

        $quiz = Quiz::query()->sole();
        $this->assertSame([80, 3, null, true], [$quiz->pass_percent, $quiz->max_attempts, $quiz->time_limit_minutes, $quiz->shuffle]);
        $this->assertSame([['text' => 'True', 'correct' => true], ['text' => 'False', 'correct' => false]], $quiz->questions[0]->options);
        $this->assertSame([['text' => 'Austin', 'correct' => false], ['text' => 'Houston', 'correct' => true]], $quiz->questions[1]->options);

        $page->call('editLesson', $quiz->lesson_id)->assertSet('quiz.questions.1.one', '1')->call('removeQuestion', 0)
            ->set(['quiz.questions.0.type' => 'multiple', 'quiz.questions.0.many' => ['0', '1']])->call('saveLesson')->assertHasNoErrors();
        $this->assertSame([true, true], array_column($quiz->refresh()->questions->sole()->options, 'correct'));
    }

    /** @param  array<string, mixed>  $change */
    #[DataProvider('badForms')]
    public function test_a_bad_quiz_is_refused(array $change, string $error): void
    {
        $form = array_replace_recursive(app(QuizWriter::class)->form(null), ['questions' => [['text' => 'Q?', 'options' => ['A', 'B'], 'one' => '0']]], $change);

        try {
            app(QuizWriter::class)->check($form);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($error, $e->errors());

            return;
        }

        $this->fail('It was accepted.');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badForms(): array
    {
        return [
            'percentage' => [['pass_percent' => '101'], 'quiz.pass_percent'],
            'no percentage' => [['pass_percent' => '0'], 'quiz.pass_percent'],
            'attempts' => [['max_attempts' => '0'], 'quiz.max_attempts'],
            'time' => [['time_limit_minutes' => 'x'], 'quiz.time_limit_minutes'],
            'kind' => [['questions' => [['type' => 'essay']]], 'quiz.questions.0.type'],
            'same answers' => [['questions' => [['options' => ['A', ' A ']]]], 'quiz.questions.0.text'],
            'nothing right' => [['questions' => [['one' => '7']]], 'quiz.questions.0.text'],
            'several without a mark' => [['questions' => [['type' => 'multiple', 'many' => []]]], 'quiz.questions.0.text'],
            'an array as answer' => [['questions' => [['options' => ['A', ['x']]]]], 'quiz.questions.0.options.1'],
        ];
    }

    public function test_a_preview_shows_answers_only_to_the_editors_of_the_course(): void
    {
        $this->quiz();
        $admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->actingAs($admin)->get(route('company.course.preview', $this->course))->assertOk()->assertSee('Colour of the sky?')->assertSee('(right)');

        $this->course->forceFill(['owner_company_id' => null])->save();
        $this->get(route('company.course.preview', $this->course))->assertOk()->assertSee('3 questions')->assertDontSee('Colour of the sky?');
        $this->actingAs($this->platformAdmin())->get(route('platform.course.preview', $this->course))->assertOk()->assertSee('(right)');
    }
}
