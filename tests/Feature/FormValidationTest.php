<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Certificates\Actions\ManageCertificateDesign;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Quizzes\Models\QuizSetting;
use App\Modules\Quizzes\Services\QuizWriter;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

/** What the forms do with values that a browser would not let through, or that say nothing. */
class FormValidationTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->superAdmin = $this->platformAdmin();
    }

    private function invitations(): Testable
    {
        return Livewire::actingAs($this->admin)->test('pages::company.invitations');
    }

    private function globalCourse(): Course
    {
        return Course::factory()->create(['owner_company_id' => null, 'status' => CourseStatus::Draft]);
    }

    private function message(Testable $page, string $field): string
    {
        return $page->errors()->first($field);
    }

    public function test_an_empty_required_form_says_what_to_enter(): void
    {
        $page = $this->invitations()->set(['name' => '   ', 'email' => ''])->call('invite')->assertHasErrors(['name', 'email', 'role']);

        $this->assertSame('This field is required. Please enter: name.', $this->message($page, 'name'));
        $this->assertSame('This field is required. Please enter: email address.', $this->message($page, 'email'));
        $this->assertDatabaseCount('invitations', 0);
    }

    /** @return array<string, array{string}> */
    public static function badAddresses(): array
    {
        return ['no at sign' => ['jane.example.com'], 'no domain' => ['jane@'], 'no domain ending' => ['jane@example'], 'local machine' => ['jane@localhost'], 'space inside' => ['jane doe@example.com'], 'two at signs' => ['jane@doe@example.com']];
    }

    #[DataProvider('badAddresses')]
    public function test_an_invitation_needs_a_full_email_address(string $address): void
    {
        $page = $this->invitations()->set(['name' => 'Jane', 'email' => $address])->call('invite')->assertHasErrors('email');

        $this->assertSame('Please enter a valid email address, such as name@example.com.', $this->message($page, 'email'));
    }

    /** @return array<string, array{string}> */
    public static function goodAddresses(): array
    {
        return ['plain' => ['jane@example.com'], 'spaces around' => ['  jane@example.com '], 'tag' => ['jane+lms@example.co.uk'], 'apostrophe' => ["o'neil@example.org"], 'umlaut' => ['jürgen@example.com']];
    }

    #[DataProvider('goodAddresses')]
    public function test_usual_email_addresses_are_accepted(string $address): void
    {
        $this->invitations()->set(['name' => 'Jane', 'email' => $address])->call('invite')->assertHasNoErrors('email');
    }

    public function test_spaces_in_optional_fields_count_as_empty(): void
    {
        $course = $this->globalCourse();

        Livewire::actingAs($this->superAdmin)->test('course-editor', ['courseId' => $course->id])
            ->set(['title' => ' Safety ', 'category' => ' ', 'design' => ' '])->call('save')->assertHasNoErrors();
        $this->assertSame(['Safety', null], [$course->fresh()->title, $course->fresh()->category_id]);

        Livewire::test('pages::platform.course', ['course' => $course])
            ->set(['practice' => $this->company->name, 'company' => (string) $this->company->id, 'from' => ' ', 'until' => ' '])->call('saveException')->assertHasNoErrors()
            ->assertSee("The setting for {$this->company->name} is saved.");
        $this->assertDatabaseHas('company_courses', ['company_id' => $this->company->id, 'available_from' => null, 'available_until' => null]);

        Livewire::test('assignment-rules')->set(['courses' => [(string) $course->id], 'role' => ' ', 'state' => ' ', 'partner' => ' ', 'from' => ' ', 'until' => ' '])->call('save')->assertHasNoErrors();
    }

    public function test_a_blank_number_is_no_limit_and_not_zero(): void
    {
        $form = [...app(QuizWriter::class)->form(null), 'time_limit_minutes' => ' ', 'max_attempts' => '  ', 'retry_wait_hours' => ' ',
            'questions' => [['type' => 'single', 'text' => 'First?', 'options' => ['Yes', 'No'], 'one' => '0', 'many' => []]]];

        $settings = app(QuizWriter::class)->check($form)['settings'];
        $this->assertSame([null, null, null], [$settings['time_limit_minutes'], $settings['max_attempts'], $settings['retry_wait_hours']]);
    }

    /** @return array<string, array{string, string}> */
    public static function badNumbers(): array
    {
        return ['letters' => ['pass_percent', 'abc'], 'negative' => ['pass_percent', '-5'], 'zero' => ['pass_percent', '0'], 'too high' => ['pass_percent', '101'], 'decimal' => ['pass_percent', '80.5'], 'missing' => ['pass_percent', ' '],
            'minutes too high' => ['time_limit_minutes', '601'], 'attempts negative' => ['max_attempts', '-1'], 'exponent' => ['max_leaves', '1e2']];
    }

    #[DataProvider('badNumbers')]
    public function test_a_quiz_refuses_numbers_out_of_range(string $field, string $value): void
    {
        try {
            app(QuizWriter::class)->check([...app(QuizWriter::class)->form(null), $field => $value]);
            $this->fail('The number was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey("quiz.{$field}", $e->errors());
        }
    }

    public function test_the_limit_for_all_quizzes_takes_spaces_as_no_limit(): void
    {
        Livewire::actingAs($this->superAdmin)->test('pages::platform.courses')->set('maxLeaves', ' ')->call('saveQuizRules')->assertHasNoErrors();
        $this->assertNull(QuizSetting::current()->max_leaves);
    }

    public function test_a_period_cannot_end_before_it_starts(): void
    {
        $dates = ['from' => '2027-03-10', 'until' => '2027-03-09'];
        $text = 'The last day must not be before the first day.';
        $course = $this->globalCourse();
        $this->actingAs($this->superAdmin);

        Livewire::test('reports')->set('report', 'completions')->set($dates)->assertHasErrors('until')->assertSee($text)->set('until', '2027-03-10')->assertHasNoErrors();
        Livewire::test('pages::platform.audit')->set($dates)->assertHasErrors('until')->assertSee($text)->set('from', '')->assertHasNoErrors();
        Livewire::test('assignment-rules')->set(['courses' => [(string) $course->id], ...$dates])->call('save')->assertHasErrors('until');
        Livewire::test('pages::platform.course', ['course' => $course])->set(['company' => (string) $this->company->id, ...$dates])->call('saveException')->assertHasErrors('until');
    }

    public function test_an_impossible_date_is_refused(): void
    {
        Livewire::actingAs($this->superAdmin)->test('pages::platform.audit')->set('from', '2027-02-30')->assertHasErrors('from')->assertSee('Please enter a complete date.')
            ->set('from', 'yesterday')->assertHasErrors('from');
    }

    public function test_a_name_is_used_only_once_but_its_own_record_can_keep_it(): void
    {
        $safety = CourseCategory::query()->create(['name' => 'Safety']);
        $text = 'Another category has this name. Please choose another one.';

        $page = Livewire::actingAs($this->superAdmin)->test('pages::platform.categories')->set('name', ' SAFETY ')->call('save')->assertHasErrors('name')->assertSee($text);
        $page->call('edit', $safety->id)->call('save')->assertHasNoErrors()->assertSee('The category is now called “Safety”.');
        $page->call('add')->set('name', 'Billing')->call('save')->assertHasNoErrors()->assertSee('The category “Billing” is added.');
    }

    public function test_the_same_name_saved_at_the_same_moment_gives_a_message(): void
    {
        $this->beforeWriting('course_categories', fn () => DB::table('course_categories')->insert(['name' => 'Safety']));
        Livewire::actingAs($this->superAdmin)->test('pages::platform.categories')->set('name', 'Safety')->call('save')->assertHasErrors('name');

        $this->beforeWriting('certificate_designs', fn () => DB::table('certificate_designs')->insert(['name' => 'Gold']));

        try {
            app(ManageCertificateDesign::class)->create('Gold', $this->superAdmin);
            $this->fail('The second design was saved.');
        } catch (ValidationException $e) {
            $this->assertSame(['name' => ['Another design has this name. Please choose another one.']], $e->errors());
        }
    }

    /** Someone else is quicker, after the check and before the record is written. */
    private function beforeWriting(string $table, callable $other): void
    {
        $isDone = false;
        DB::connection()->beforeExecuting(function (string $query) use ($table, $other, &$isDone): void {
            if (! $isDone && str_starts_with($query, "insert into `{$table}`")) {
                $isDone = true;
                $other();
            }
        });
    }

    public function test_questions_in_an_unknown_shape_are_refused(): void
    {
        $course = Course::factory()->for($this->company, 'owner')->create(['status' => CourseStatus::Draft]);
        $section = CourseSection::factory()->for($course)->create();
        $page = fn (): Testable => Livewire::actingAs($this->admin)->test('course-content', ['companyId' => $this->company->id, 'courseId' => $course->id])->call('newLesson', $section->id)->set('type', 'quiz');

        foreach (['x', ['x'], [['type' => 'single']], [['type' => ['a'], 'text' => '', 'options' => [], 'one' => '', 'many' => []]], [['type' => 'single', 'text' => '', 'options' => [['a']], 'one' => '', 'many' => []]]] as $questions) {
            $page()->set('quiz.questions', $questions)->assertStatus(400);
        }

        $page()->set('quiz.questions.0.type', 'essay')->set('lessonTitle', 'Test')->call('saveLesson')->assertHasErrors('quiz.questions.0.type')->assertSee('Choose the kind of this question.');
        $this->assertDatabaseCount('lessons', 0);
    }

    public function test_a_list_instead_of_a_certificate_number_is_no_error(): void
    {
        $this->actingAs($this->admin)->get('/certificates/verify?number[]=x')->assertOk();
    }

    public function test_a_locked_field_cannot_be_changed_by_a_request(): void
    {
        $course = $this->globalCourse();

        $this->expectExceptionMessage('Cannot update locked property: [courseId]');
        Livewire::actingAs($this->superAdmin)->test('course-editor', ['courseId' => $course->id])->set('courseId', 99);
    }

    public function test_messages_never_show_internal_names(): void
    {
        $page = Livewire::actingAs($this->superAdmin)->test('assignment-rules')->set('courses', ['x'])->call('save')->assertHasErrors('courses.*');
        $this->assertStringNotContainsString('courses.0', implode(' ', $page->errors()->all()));
    }

    public function test_changes_to_content_are_confirmed(): void
    {
        $course = Course::factory()->for($this->company, 'owner')->create(['status' => CourseStatus::Draft]);

        Livewire::actingAs($this->admin)->test('course-content', ['companyId' => $this->company->id, 'courseId' => $course->id])
            ->set('newSection', '  ')->call('addSection')->assertHasErrors('newSection')
            ->set('newSection', 'Basics')->call('addSection')->assertHasNoErrors()->assertSee('The section “Basics” is added.')
            ->call('newLesson', $course->sections()->sole()->id)->assertDontSee('is added.')
            ->set(['lessonTitle' => 'Welcome', 'body' => '<p>Hello</p>'])->call('saveLesson')->assertHasNoErrors()->assertSee('The lesson “Welcome” is saved.')
            ->call('removeLesson', $course->lessons()->sole()->id)->assertSee('The lesson is removed.');
    }
}
