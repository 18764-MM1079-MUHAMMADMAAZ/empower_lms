<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Certificates\Actions\IssueCertificate;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Departments\Models\Department;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Reports\Services\ReportBuilder;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private Company $other;

    private User $admin;

    private CompanyMember $ann;

    private CompanyMember $bob;

    private CompanyMember $stranger;

    private Course $course;

    private Department $clinic;

    /** Ann (in the clinic) finished the course, Bob is half way, and Zoe of another practice did everything too. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->travelTo('2026-06-10 12:00:00');
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        $this->other = Company::factory()->create(['name' => 'Lakeside']);
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin, User::factory()->create(['name' => 'Adam Admin', 'email' => 'adam@clinic.test']))->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee', 'email' => 'ann@clinic.test']));
        $this->bob = $this->member($this->company, user: User::factory()->create(['name' => 'Bob Ray', 'email' => 'bob@clinic.test']));
        $this->stranger = $this->member($this->other, AccessRole::CompanyAdmin, User::factory()->create(['name' => 'Zoe Stranger', 'email' => 'zoe@lake.test']));
        $this->clinic = $this->department($this->company, 'Clinical', $this->ann);
        $this->department($this->other, 'Lake team', $this->stranger);

        $this->course = Course::factory()->create(['title' => 'HIPAA Privacy']);
        $section = CourseSection::factory()->for($this->course)->create();
        $lessons = [Lesson::factory()->for($section, 'section')->create(), Lesson::factory()->for($section, 'section')->create(['title' => 'Final test', 'type' => LessonType::Quiz, 'body' => null])];
        $quiz = Quiz::factory()->for($lessons[1])->question('Is it safe?', ['Yes', 'No'], ['No'])->create();

        foreach ([$this->ann, $this->stranger] as $member) {
            CompanyEntitlement::factory()->for($member->company)->create();
            $enrollment = Enrollment::factory()->for($member, 'member')->for($this->course)->completed()->create(['enrolled_at' => '2026-05-01', 'completed_at' => '2026-06-01 09:00:00']);
            app(IssueCertificate::class)->for($enrollment);
            (new QuizAttempt)->forceFill(['enrollment_id' => $enrollment->id, 'quiz_id' => $quiz->id, 'number' => 1, 'questions' => [], 'answers' => [], 'pass_percent' => 80, 'started_at' => now(), 'submitted_at' => '2026-05-20 10:00:00', 'correct' => 1, 'score_percent' => 100, 'passed' => true])->save();
            app(SuspendMembership::class)->handle($this->member($member->company, user: User::factory()->create(['name' => 'Gone from '.$member->company->name])), SuspensionReason::RemovedByCompany);
        }

        $open = Enrollment::factory()->for($this->bob, 'member')->for($this->course)->create(['enrolled_at' => '2026-06-05 12:00:00']);
        DB::table('lesson_progress')->insert(['enrollment_id' => $open->id, 'lesson_id' => $lessons[0]->id, 'course_id' => $this->course->id, 'opened_at' => now(), 'completed_at' => now()]);
    }

    private function department(Company $company, string $name, CompanyMember $member): Department
    {
        $department = Department::factory()->for($company)->create(['name' => $name]);
        $department->members()->attach($member->id, ['company_id' => $company->id]);

        return $department;
    }

    private function manager(Department $department): User
    {
        $member = $this->member($department->company);
        DB::table('department_managers')->insert(['company_id' => $department->company_id, 'department_id' => $department->id, 'company_member_id' => $member->id]);

        return $member->user;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, string|int|null>>
     */
    private function rows(ReportKind $kind, User $reader, ?Company $company, array $filters = []): array
    {
        $reports = app(ReportBuilder::class);
        $columns = $reports->columns($kind, $company === null);

        return $reports->query($kind, $reader, $company?->id, ReportFilters::of($filters))->get()->map(fn (object $row): array => $reports->row($kind, $row, $columns))->all();
    }

    /** @return array<string, array{ReportKind}> */
    public static function kinds(): array
    {
        return array_column(array_map(fn (ReportKind $kind): array => [$kind->value, [$kind]], ReportKind::cases()), 1, 0);
    }

    #[DataProvider('kinds')]
    public function test_a_report_never_shows_another_practice(ReportKind $kind): void
    {
        if ($kind->isForPlatform()) {
            $this->assertThrows(fn () => $this->rows($kind, $this->admin, $this->company), AuthorizationException::class);
            $this->assertThrows(fn () => $this->rows($kind, $this->admin, null), AuthorizationException::class);

            return;
        }

        $rows = json_encode($this->rows($kind, $this->admin, $this->company));
        $this->assertNotSame('[]', $rows);
        $this->assertStringNotContainsStringIgnoringCase('lake', $rows);
        $this->assertStringNotContainsString('Zoe', $rows);

        // Nor for the other practice, or for all together.
        $this->assertThrows(fn () => $this->rows($kind, $this->admin, $this->other), AuthorizationException::class);
        $this->assertThrows(fn () => $this->rows($kind, $this->admin, null), AuthorizationException::class);
        $this->assertThrows(fn () => $this->rows($kind, $this->ann->user, $this->company), AuthorizationException::class);
    }

    #[DataProvider('kinds')]
    public function test_a_department_manager_gets_only_their_department(ReportKind $kind): void
    {
        $manager = $this->manager($this->clinic);

        if ($kind->isForPlatform() || $kind->isForWholeCompany()) {
            $this->assertThrows(fn () => $this->rows($kind, $manager, $this->company), AuthorizationException::class);

            return;
        }

        $this->department($this->company, 'Front desk', $this->bob);
        $rows = json_encode($this->rows($kind, $manager, $this->company));

        foreach (['Bob', 'Adam', 'Zoe', 'Gone', 'Front desk', 'Lake'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $rows);
        }

        $this->assertSame(in_array($kind, [ReportKind::Unfinished, ReportKind::Roles, ReportKind::Suspensions], true), $rows === '[]');
    }

    #[DataProvider('kinds')]
    public function test_platform_admins_see_every_practice(ReportKind $kind): void
    {
        (new ProvisioningRequest)->forceFill(['external_user_id' => '9', 'partner' => 'talkehr', 'external_practice_id' => '7', 'claims' => ['name' => 'Fay Failed', 'email' => 'fay@lake.test', 'practice' => ['name' => 'Riverside Lakeside']], 'training_role_id' => $this->ann->training_role_id, 'role_source' => 'user', 'status' => ProvisioningStatus::Failed, 'attempts' => 5, 'last_error' => 'server_error'])->save();
        IntegrationLog::query()->create(['correlation_id' => (string) Str::uuid(), 'direction' => 'outgoing', 'operation' => 'Riverside Lakeside', 'attempt' => 1, 'http_status' => 500, 'duration_ms' => 100, 'error_code' => 'server_error']);

        $rows = json_encode($this->rows($kind, $this->platformAdmin(), null));
        $this->assertStringContainsString($kind === ReportKind::Unfinished ? 'Bob' : 'Lakeside', $rows);
        $this->assertStringContainsString('Riverside', $rows);
    }

    public function test_the_numbers_are_right(): void
    {
        $people = collect($this->rows(ReportKind::People, $this->admin, $this->company))->keyBy('person');
        $this->assertSame([0, 1, 'Active'], [$people['Ann Lee']['open_courses'], $people['Ann Lee']['finished_courses'], $people['Ann Lee']['status']]);
        $this->assertSame('Suspended', $people['Gone from Riverside']['status']);

        $this->assertSame([['person' => 'Bob Ray', 'email' => 'bob@clinic.test', 'course' => 'HIPAA Privacy', 'enrolled' => '2026-06-05', 'days' => 5, 'percent' => '50%', 'status' => 'Enrolled']], $this->rows(ReportKind::Unfinished, $this->admin, $this->company));

        $finished = $this->rows(ReportKind::Finished, $this->admin, $this->company);
        $this->assertSame(['Ann Lee', '2026-06-01'], [$finished[0]['person'], $finished[0]['finished']]);
        $this->assertStringStartsWith('EMP-', $finished[0]['certificate']);

        $quiz = $this->rows(ReportKind::QuizResults, $this->admin, $this->company);
        $this->assertSame(['Final test', 1, '2026-05-20 10:00', '100%', '80%', 'Passed'], [$quiz[0]['quiz'], $quiz[0]['attempt'], $quiz[0]['handed_in'], $quiz[0]['score'], $quiz[0]['needed'], $quiz[0]['result']]);

        $this->assertSame([['department' => 'Clinical', 'parent' => null, 'people' => 1, 'open_courses' => 0, 'finished_courses' => 1, 'percent' => '100%']], $this->rows(ReportKind::Departments, $this->admin, $this->company));

        $this->manager($this->clinic);
        $roles = $this->rows(ReportKind::Roles, $this->admin, $this->company);
        $this->assertEqualsCanonicalizing([['Company Admin', null], [null, 'Clinical']], array_map(fn (array $row): array => [$row['roles'], $row['manages']], $roles));

        CompanyEntitlement::query()->where('company_id', $this->company->id)->update(['missing_since' => now()]);
        $this->assertSame('No', $this->rows(ReportKind::Packages, $this->admin, $this->company)[0]['gives_access']);
        $companies = collect($this->rows(ReportKind::Companies, $this->platformAdmin(), null))->keyBy('company');
        $this->assertSame(['No', 'Yes', '50%', '100%'], [$companies['Riverside']['gives_access'], $companies['Lakeside']['gives_access'], $companies['Riverside']['percent'], $companies['Lakeside']['percent']]);
    }

    public function test_the_filters_narrow_a_report(): void
    {
        $names = fn (array $filters, ReportKind $kind = ReportKind::Enrollments, ?Company $company = null): array => array_column($this->rows($kind, $this->admin, $company ?? $this->company, $filters), 'person');
        $other = Course::factory()->create();

        $this->assertSame(['Bob Ray', 'Ann Lee'], $names([]));
        $this->assertSame(['Ann Lee'], $names(['departmentId' => (string) $this->clinic->id]));
        $this->assertSame(['Bob Ray'], $names(['person' => 'bob@']));
        $this->assertSame([], $names(['person' => '%']));
        $this->assertSame([], $names(['courseId' => (string) $other->id]));
        $this->assertSame(['Bob Ray'], $names(['from' => '2026-05-02']));
        $this->assertSame(['Ann Lee'], $names(['until' => '2026-05-01']));
        $this->assertSame(['Ann Lee'], $names(['until' => '2026-06-01', 'from' => '2026-06-01'], ReportKind::Finished));

        // A department of another practice, and nonsense.
        $this->assertSame([], $names(['departmentId' => (string) Department::query()->where('company_id', $this->other->id)->value('id')]));
        $this->assertCount(2, $names(['departmentId' => '1 or 1=1', 'courseId' => ['x'], 'from' => 'yesterday', 'until' => "2026-01-01'--"]));

        $admin = $this->platformAdmin();
        $this->assertSame(['Zoe Stranger'], array_column($this->rows(ReportKind::Enrollments, $admin, null, ['practice' => 'lake']), 'person'));
    }

    public function test_an_office_manager_sees_reports_and_nothing_else(): void
    {
        $office = $this->member($this->company, AccessRole::OfficeManager)->user;

        $this->actingAs($office)->get(route('company.reports'))->assertOk()->assertSee('Bob Ray')->assertDontSee('Zoe Stranger');
        $this->get(route('company.overview'))->assertOk()->assertSee('Riverside');
        $this->get(route('company.people'))->assertForbidden();
        $this->get(route('company.person', $this->ann))->assertNotFound();
        $this->get(route('company.enrollments'))->assertForbidden();
        $this->assertNotContains(ReportKind::Companies, app(ReportAccess::class)->kinds($office, $this->company->id));
    }

    public function test_the_page_changes_report_and_filters(): void
    {
        $page = Livewire::actingAs($this->admin)->test('reports', ['companyId' => $this->company->id])->assertSee('Bob Ray');
        $page->set('report', 'unfinished')->assertSee('50%')->assertDontSee('Ann Lee')->set('courseId', '999')->assertSee('Nothing to show')->set('courseId', '');
        $page->set('from', 'x')->assertHasErrors('from');

        // A report that is not theirs falls back to one that is.
        $page->set('from', '')->set('report', 'companies')->assertDontSee('Lakeside')->assertSee('Ann Lee');
        $this->assertThrows(fn () => $page->set('companyId', null));

        // Their rights ended while the page was open.
        $page->assertOk();
        app(SuspendMembership::class)->handle(CompanyMember::query()->where('user_id', $this->admin->id)->sole(), SuspensionReason::RemovedByCompany);
        $page->set('report', 'people')->assertStatus(419);
    }

    public function test_a_practice_that_was_switched_elsewhere_is_not_mixed_up(): void
    {
        $this->member($this->other, AccessRole::CompanyAdmin, $this->admin);
        $this->actingAs($this->admin)->withSession(['company_id' => $this->company->id]);
        $page = Livewire::test('reports', ['companyId' => $this->company->id])->assertOk();
        $overview = Livewire::test('pages::company.overview')->assertOk();

        $this->withSession(['company_id' => $this->other->id]);
        $page->set('person', 'a')->assertStatus(419);
        $overview->call('$refresh')->assertStatus(419);
    }

    public function test_the_overview_counts_only_what_the_reader_may_see(): void
    {
        $this->actingAs($this->admin);
        $page = Livewire::test('pages::company.overview')->assertSee('Adam Admin')->assertDontSee('Lakeside');
        $this->assertSame(['Active people' => 3, 'Unfinished courses' => 1, 'Finished in the last 30 days' => 1, 'Finished of all courses' => '50%'], $page->viewData('numbers'));
        $this->assertSame([1, 2], [$page->viewData('courses')[0]['progress']->done, $page->viewData('courses')[0]['progress']->total]);

        $this->actingAs($this->manager($this->clinic));
        $this->assertSame(['Active people' => 1, 'Unfinished courses' => 0, 'Finished in the last 30 days' => 1, 'Finished of all courses' => '100%'], Livewire::test('pages::company.overview')->viewData('numbers'));

        $this->actingAs($this->ann->user)->get(route('company.overview'))->assertForbidden();
        $this->get(route('company.reports'))->assertForbidden();
    }

    public function test_the_platform_overview_and_reports_are_for_platform_admins(): void
    {
        $this->actingAs($this->platformAdmin())->get(route('platform.reports'))->assertOk()->assertSee('Zoe Stranger');
        $page = Livewire::test('pages::platform.overview')->assertOk()->assertSee(['Nothing is waiting for you', 'Practices with the most unfinished training']);
        $this->assertSame(['Active practices' => 2, 'With a training package' => 2, 'Active people' => 4, 'Unfinished courses' => 1, 'Finished courses' => 2, 'Certificates' => 2], $page->viewData('numbers'));

        $this->actingAs($this->admin)->get(route('platform.reports'))->assertNotFound();
        $this->get(route('platform.overview'))->assertNotFound();
        Livewire::test('reports')->assertNotFound();
        Livewire::test('pages::platform.overview')->assertNotFound();
        Livewire::test('pages::platform.reports')->assertNotFound();
    }

    #[DataProvider('kinds')]
    public function test_the_pages_show_every_row_once_and_in_order(ReportKind $kind): void
    {
        $reports = app(ReportBuilder::class);
        $query = $reports->query($kind, $this->platformAdmin(), null, ReportFilters::of([]));
        $all = $query->clone()->get();
        $rows = collect();

        foreach (range(1, max(1, $all->count())) as $number) {
            Paginator::currentPageResolver(fn (): int => $number);
            $page = $reports->page($query, 1);
            $this->assertSame($all->count(), $page->total());
            $rows->push(...$page->items());
        }

        $this->assertEquals($all, $rows);
    }
}
