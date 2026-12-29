<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Companies\Actions\InviteMember;
use App\Modules\Companies\Http\InvitationController;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Data\EntitlementList;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningRefusal;
use App\Modules\Integrations\Marketplace\Services\ReconciliationPlanner;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Services\ReportBuilder;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Services\CompanyAccess;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\Support\FakeMoodle;
use Tests\TestCase;

class MoodleImportTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08mdat";

    private const AUGUST = 1_787_716_800;

    private const DECEMBER = 1_796_250_000;

    private FakeMoodle $moodle;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Storage::fake('lessons');
        $this->seed(ReferenceDataSeeder::class);
        $this->moodle = new FakeMoodle;
        $this->fill();
    }

    protected function tearDown(): void
    {
        $this->moodle->remove();

        parent::tearDown();
    }

    /** Two practices, a course with everything, one of slides, and people in all situations. */
    private function fill(): void
    {
        $moodle = $this->moodle;
        $clinic = $moodle->add('company', ['name' => 'Example &amp; Clinic', 'code' => 'TEHR-1011163']);
        $lakeside = $moodle->add('company', ['name' => 'Lakeside', 'code' => 'lake']);
        $top = $moodle->add('department', ['name' => 'Example Clinic', 'company' => $clinic, 'parent' => 0]);
        $nursing = $moodle->add('department', ['name' => 'Nursing', 'company' => $clinic, 'parent' => $top]);

        $jane = $moodle->user('Jane', ['username' => 'mp_53', 'idnumber' => '53', 'email' => 'jane@practice.test']);
        $ann = $moodle->user('Ann');
        $bob = $moodle->user('Bob', ['username' => 'bob@example.test.1790000000', 'email' => md5('bob'), 'deleted' => 1]);
        // An ID number alone is no proof: anyone who edits profiles in Moodle can write one.
        $eve = $moodle->user('Eve', ['idnumber' => '53']);
        $moodle->user('Nobody');

        foreach ([[$clinic, $jane, $nursing], [$clinic, $ann, $top], [$lakeside, $eve, 0], [$lakeside, $ann, 0]] as [$company, $user, $department]) {
            $moodle->add('company_users', ['companyid' => $company, 'userid' => $user, 'departmentid' => $department]);
        }

        $category = $moodle->add('course_categories', ['name' => 'Compliance']);
        $privacy = $moodle->add('course', ['fullname' => 'Privacy', 'summary' => '<p>Rules &amp; rights</p>', 'visible' => 1, 'category' => $category]);
        $video = $moodle->activity($privacy, 'resource', ['name' => 'Watch']);
        $moodle->file($video, 'mod_resource', UploadedFile::fake()->createWithContent('watch.mp4', self::MP4));
        $overview = $moodle->activity($privacy, 'resource', ['name' => 'Overview']);
        $moodle->file($overview, 'mod_resource', UploadedFile::fake()->createWithContent('overview.pdf', "%PDF-1.4\n%%EOF\n"));
        $moodle->activity($privacy, 'label', ['name' => 'A label']);
        $test = $moodle->activity($privacy, 'quiz', ['name' => 'Test', 'timelimit' => 1150, 'attempts' => 3, 'grade' => 15, 'sumgrades' => 3, 'shuffleanswers' => 1], 1);
        $moodle->add('grade_items', ['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => 1, 'gradepass' => 10]);
        $first = $moodle->question(1, 1, '<p>Who &amp; what?</p>', ['Both' => true, 'None' => false, 'One' => false]);
        $second = $moodle->question(1, 2, 'Is it so?', ['True' => true, 'False' => false]);
        $third = $moodle->question(1, 3, 'Which?', ['This' => false, 'That' => true]);

        $template = $moodle->add('customcert_templates', ['name' => 'Privacy Certificate']);
        $page = $moodle->add('customcert_pages', ['templateid' => $template, 'width' => 297, 'height' => 210]);
        $customcert = $moodle->activity($privacy, 'customcert', ['name' => 'Certificate', 'templateid' => $template], 2);
        $context = $moodle->file($customcert, 'mod_customcert', UploadedFile::fake()->image('back.jpg', 60, 40), 'image');
        $moodle->add('customcert_elements', ['pageid' => $page, 'element' => 'bgimage', 'data' => json_encode(['contextid' => (string) $context, 'filearea' => 'image', 'filename' => 'back.jpg']), 'sequence' => 1]);
        $moodle->add('customcert_elements', ['pageid' => $page, 'element' => 'studentname', 'posx' => 90, 'posy' => 91, 'font' => 'times', 'fontsize' => 23, 'colour' => '#1C3456', 'refpoint' => 1, 'sequence' => 2]);
        $moodle->add('customcert_elements', ['pageid' => $page, 'element' => 'date', 'posx' => 261, 'posy' => 63, 'font' => 'timesb', 'fontsize' => 16, 'colour' => '#000000', 'refpoint' => 1, 'sequence' => 3]);

        $texas = $moodle->add('course', ['fullname' => 'Texas', 'visible' => 1, 'category' => 0]);
        $slides = $moodle->activity($texas, 'scorm', ['name' => 'Slides']);

        foreach (['slide-10.png' => 30, 'slide-02.png' => 20, 'logo.png' => 10] as $name => $size) {
            $moodle->file($slides, 'mod_scorm', UploadedFile::fake()->image($name, 40, $size));
        }

        foreach ([$privacy, $texas] as $course) {
            $moodle->add('enrol', ['courseid' => $course]);
        }

        // Jane finished twice in the past, Ann passed the quiz, Bob had finished before he left, Eve is no longer enrolled.
        foreach ([1 => [$jane, $ann], 2 => [$ann]] as $enrol => $users) {
            foreach ($users as $user) {
                $moodle->add('user_enrolments', ['enrolid' => $enrol, 'userid' => $user]);
            }
        }

        $track = fn (int $user, int $company, int $course, int $enrolled, ?int $done = null, float $score = 0, string $name = 'Privacy'): int => $moodle->add('local_iomad_track', ['userid' => $user, 'companyid' => $company, 'courseid' => $course, 'coursename' => $name, 'timeenrolled' => $enrolled, 'timecompleted' => $done, 'finalscore' => $score, 'modifiedtime' => $enrolled + 50]);
        $track($jane, $clinic, $privacy, self::AUGUST, self::AUGUST + 1000, 93.75);
        $janeAgain = $track($jane, $clinic, $privacy, self::DECEMBER);
        $track($ann, $clinic, $privacy, self::DECEMBER);
        $annTexas = $track($ann, $clinic, $texas, self::DECEMBER, name: 'Texas');
        $track($bob, $clinic, $privacy, self::AUGUST, self::AUGUST + 2000);
        $track($eve, $lakeside, $privacy, self::AUGUST);
        // Courses that no longer exist there: one that somebody has finished, and one that nobody has.
        $track($ann, $clinic, 98, self::AUGUST, self::AUGUST + 3000, name: 'Old course');
        $track($ann, $clinic, 99, self::AUGUST, name: 'Never used');

        $moodle->add('course_modules_completion', ['coursemoduleid' => $video, 'userid' => $ann, 'completionstate' => 1, 'timemodified' => self::DECEMBER + 100]);
        $moodle->add('course_modules_completion', ['coursemoduleid' => $test, 'userid' => $ann, 'completionstate' => 2, 'timemodified' => self::DECEMBER + 2000]);
        $moodle->add('course_modules_completion', ['coursemoduleid' => $overview, 'userid' => $ann, 'completionstate' => 0, 'timemodified' => self::DECEMBER]);
        $moodle->attempt(1, $ann, 1, 1, self::DECEMBER + 900, [[$first[0], $first[1], 1], [$second[0], $second[1], 0], [$third[0], $third[1], 0]]);
        // Shown in another order: the place counts, not the answer's ID.
        $moodle->attempt(1, $ann, 2, 2, self::DECEMBER + 2000, [[$first[0], array_reverse($first[1]), 2], [$second[0], $second[1], 1], [$third[0], $third[1], 1]]);
        $moodle->add('customcert_issues', ['userid' => $ann, 'customcertid' => 1, 'code' => 'aB3dE0gH1l', 'timecreated' => self::DECEMBER + 90000]);

        $this->ids = compact('clinic', 'lakeside', 'jane', 'ann', 'bob', 'eve', 'privacy', 'texas', 'video', 'janeAgain', 'annTexas');
    }

    private function import(string $options = '--force'): void
    {
        $this->artisan('lms:import-moodle '.$options)->assertSuccessful();
    }

    private function enrollment(string $email, string $course, string $status): Enrollment
    {
        return Enrollment::query()->with(['certificate', 'member.user', 'company'])->where('status', $status)
            ->whereHas('member.user', fn ($user) => $user->where('email', $email))->whereHas('course', fn ($query) => $query->where('title', $course))->sole();
    }

    public function test_practices_people_and_departments_are_taken_over(): void
    {
        $this->import();

        $clinic = Company::query()->where('name', 'Example & Clinic')->sole();
        $this->assertSame(['talkehr', '1011163'], [$clinic->partner->value, $clinic->external_practice_id]);
        $this->assertNull(Company::query()->where('name', 'Lakeside')->sole()->external_practice_id);
        $this->assertSame(['ann@example.test', 'bob@example.test', 'eve@example.test', 'jane@practice.test'], User::query()->orderBy('email')->pluck('email')->all());

        // Only the account that the Marketplace itself had marked is linked.
        $identity = ExternalIdentity::query()->with('user')->sole();
        $this->assertSame(['53', 'Jane Moodle'], [$identity->external_user_id, $identity->user->name]);

        $jane = CompanyMember::query()->with('trainingRole')->whereBelongsTo($identity->user)->sole();
        $this->assertSame(['from_moodle', 'import', false, true], [$jane->trainingRole->key, $jane->role_source->value, $jane->has_arrived, $jane->isActive()]);
        $this->assertSame([$jane->id], $clinic->departments()->sole()->members()->pluck('company_members.id')->all());
        $this->assertFalse(CompanyMember::query()->whereRelation('user', 'email', 'bob@example.test')->sole()->isActive());
        $this->assertDatabaseCount('company_members', 5);
        $this->assertDatabaseCount('model_has_roles', 0);
        Notification::assertNothingSent();
    }

    public function test_courses_come_with_files_quizzes_and_certificate_design(): void
    {
        $this->import();

        $privacy = Course::query()->with(['category', 'sections'])->where('title', 'Privacy')->sole();
        $this->assertSame(['Rules & rights', 'Compliance', CourseStatus::Published, true], [$privacy->description, $privacy->category->name, $privacy->status, $privacy->gives_certificate]);
        $this->assertSame(['Training', 'Quiz'], $privacy->sections->pluck('title')->all());
        $this->assertSame([['Watch', 'video', true], ['Overview', 'pdf', false], ['Test', 'quiz', true]], $privacy->lessons()->orderBy('id')->get()->map(fn (Lesson $lesson): array => [$lesson->title, $lesson->type->value, $lesson->is_required])->all());

        $file = LessonFile::query()->where('original_name', 'watch.mp4')->sole();
        $this->assertSame(self::MP4, Storage::disk('lessons')->get($file->path));

        $quiz = Quiz::query()->with('questions')->sole();
        $this->assertSame([67, 3, 20, true], [$quiz->pass_percent, $quiz->max_attempts, $quiz->time_limit_minutes, $quiz->shuffle]);
        $this->assertSame([['Who & what?', 'single'], ['Is it so?', 'true_false'], ['Which?', 'single']], $quiz->questions->map(fn ($question): array => [$question->text, $question->type->value])->all());
        $this->assertEquals([['text' => 'This', 'correct' => false], ['text' => 'That', 'correct' => true]], $quiz->questions[2]->options);

        $texas = Course::query()->where('title', 'Texas')->sole();
        $this->assertFalse($texas->gives_certificate);
        $slides = Storage::disk('lessons')->get($texas->lessons()->sole()->file->path);
        $this->assertStringStartsWith('%PDF-', $slides);
        $this->assertSame(2, preg_match_all('~/Type /Page\b(?!s)~', $slides));

        $design = CertificateDesign::query()->with('currentVersion')->sole();
        $this->assertSame([$design->id, 'Privacy'], [$privacy->certificate_design_id, $design->name]);
        $layout = $design->currentVersion->layout();
        $this->assertSame(['a4', 'landscape', '{name}', '{finished}'], [$layout->paper, $layout->orientation, $layout->elements[0]['text'], $layout->elements[1]['text']]);
        $this->assertEquals([0, 180, 'center', 'times', false], [$layout->elements[0]['x'], $layout->elements[0]['width'], $layout->elements[0]['align'], $layout->elements[0]['font'], $layout->elements[0]['bold']]);
        $this->assertEquals([225, 72, true], [$layout->elements[1]['x'], $layout->elements[1]['width'], $layout->elements[1]['bold']]);
        Storage::disk('lessons')->assertExists($design->currentVersion->background_path);
    }

    public function test_training_history_and_certificates_are_taken_over(): void
    {
        $this->import();

        // Jane: finished in August, enrolled again in December.
        $past = $this->enrollment('jane@practice.test', 'Privacy', 'completed');
        $this->assertSame([1, 93, self::AUGUST, self::AUGUST + 1000, 'import'], [$past->cycle, $past->imported_score, $past->enrolled_at->getTimestamp(), $past->completed_at->getTimestamp(), $past->assignment_source->value]);
        $this->assertSame(2, $this->enrollment('jane@practice.test', 'Privacy', 'active')->cycle);
        $this->assertMatchesRegularExpression('/\AEMP-/', $past->certificate->number);
        $this->assertTrue($past->certificate->issued_at->isToday());

        // Ann: Moodle had not marked the course as finished, but she had done everything and has a certificate.
        $ann = $this->enrollment('ann@example.test', 'Privacy', 'completed');
        $this->assertSame([self::DECEMBER + 2000, 'aB3dE0gH1l', self::DECEMBER + 90000], [$ann->completed_at->getTimestamp(), $ann->certificate->number, $ann->certificate->issued_at->getTimestamp()]);
        $this->assertSame([2, 2], [LessonProgress::query()->whereBelongsTo($ann)->count(), LessonProgress::query()->whereNotNull('completed_at')->count()]);

        [$first, $second] = QuizAttempt::query()->where('enrollment_id', $ann->id)->orderBy('number')->get()->all();
        $this->assertSame([1, 33, false, 1], [$first->number, $first->score_percent, $first->passed, $first->correct]);
        $this->assertSame([2, 66, 2], [$second->number, $second->score_percent, $second->correct]);
        $this->assertSame([[2], [1], [1]], array_values($first->answers));
        $this->assertSame([['One', false], ['None', false], ['Both', true]], array_map(fn (array $option): array => [$option['text'], $option['correct']], $second->questions[0]['options']));
        $this->assertSame([1 => true, 2 => false, 3 => true], $second->results());

        // Bob has left, Eve was taken out of the course, and one course no longer exists.
        $this->assertNotNull($this->enrollment('bob@example.test', 'Privacy', 'completed')->certificate);
        $this->assertSame(self::AUGUST + 50, $this->enrollment('eve@example.test', 'Privacy', 'withdrawn')->withdrawn_at->getTimestamp());
        $old = $this->enrollment('ann@example.test', 'Old course', 'completed');
        $this->assertNull($old->certificate);
        $this->assertSame(CourseStatus::Archived, $old->course()->sole()->status);
        $this->assertDatabaseMissing('courses', ['title' => 'Never used']);
        $this->assertDatabaseCount('enrollments', 7);
    }

    public function test_a_certificate_from_moodle_is_checked_and_downloaded_with_its_number(): void
    {
        $this->import();
        $certificate = Certificate::query()->where('number', 'aB3dE0gH1l')->sole();

        $this->get(route('certificate.verify', 'aB3dE0gH1l'))->assertOk()->assertSee('This certificate is valid')->assertSee('Ann Moodle');
        $this->get(route('certificate.verify', 'aB3dE0gH1'))->assertSee('No certificate found');
        $this->actingAs($certificate->user)->get(route('certificate.download', $certificate))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_reports_show_the_history(): void
    {
        $this->import();
        $query = app(ReportBuilder::class)->query(ReportKind::Finished, $admin = $this->platformAdmin(), null, ReportFilters::of([]));

        $this->assertEqualsCanonicalizing([['Jane Moodle', 93], ['Ann Moodle', 66], ['Bob Moodle', null], ['Ann Moodle', null]], $query->get()->map(fn (object $row): array => [$row->person, $row->score])->all());
        $this->actingAs($admin)->get(route('platform.companies'))->assertSeeInOrder(['Example &amp; Clinic', '1011163', 'Lakeside', 'Not linked'], false);
    }

    public function test_a_second_run_only_adds_what_is_new(): void
    {
        $this->import();
        $tables = ['companies', 'users', 'company_members', 'courses', 'lessons', 'quiz_questions', 'enrollments', 'lesson_progress', 'quiz_attempts', 'certificates', 'certificate_designs', 'moodle_records', 'external_identities', 'membership_suspensions', 'department_members'];
        $count = fn (): array => array_map(fn (string $table): int => $this->app['db']->table($table)->count(), $tables);
        $before = $count();
        $files = count(Storage::disk('lessons')->allFiles());
        Course::query()->where('title', 'Privacy')->update(['title' => 'Privacy, improved']);

        $this->import();
        $this->assertSame($before, $count());
        $this->assertCount($files, Storage::disk('lessons')->allFiles());
        $this->assertDatabaseHas('courses', ['title' => 'Privacy, improved']);

        // Meanwhile in Moodle: Ann finishes, a colleague starts, the Marketplace links a practice and a person.
        $this->moodle->change('local_iomad_track', $this->ids['annTexas'], ['timecompleted' => self::DECEMBER + 500, 'finalscore' => 100]);
        $new = $this->moodle->user('Carl');
        $this->moodle->add('company_users', ['companyid' => $this->ids['lakeside'], 'userid' => $new]);
        $this->moodle->change('company', $this->ids['lakeside'], ['code' => 'CC-77']);
        $this->moodle->change('user', $this->ids['ann'], ['username' => 'mp_60', 'idnumber' => '60']);

        $this->import();
        $done = $this->enrollment('ann@example.test', 'Texas', 'completed');
        $this->assertSame([self::DECEMBER + 500, 100], [$done->completed_at->getTimestamp(), $done->imported_score]);
        $this->assertDatabaseHas('users', ['email' => 'carl@example.test']);
        $this->assertDatabaseHas('companies', ['name' => 'Lakeside', 'partner' => 'cch', 'external_practice_id' => '77']);
        $this->assertDatabaseHas('external_identities', ['external_user_id' => '60', 'user_id' => $done->member->user_id]);
        $this->assertDatabaseCount('enrollments', $before[6]);
        Notification::assertNothingSent();
    }

    public function test_learning_belongs_to_one_enrollment_however_often_it_runs(): void
    {
        // Ann is also enrolled for her other practice. Moodle keeps her learning only once.
        $this->moodle->add('local_iomad_track', ['userid' => $this->ids['ann'], 'companyid' => $this->ids['lakeside'], 'courseid' => $this->ids['privacy'], 'coursename' => 'Privacy', 'timeenrolled' => self::DECEMBER - 5000]);
        $this->import();
        $this->import();
        $this->assertSame('Lakeside', $this->enrollment('ann@example.test', 'Privacy', 'completed')->company->name);
        $this->enrollment('ann@example.test', 'Privacy', 'active');

        // Enrolled again in January: what she did in December does not count, a new pass does.
        $this->moodle->add('local_iomad_track', ['userid' => $this->ids['ann'], 'companyid' => $this->ids['lakeside'], 'courseid' => $this->ids['privacy'], 'coursename' => 'Privacy', 'timeenrolled' => self::DECEMBER + 3_000_000]);
        $this->import();
        $this->assertSame(1, Enrollment::query()->where('cycle', 2)->whereRelation('member.user', 'email', 'ann@example.test')->where('status', 'active')->count());
        $this->assertSame(1, Certificate::query()->whereRelation('user', 'email', 'ann@example.test')->count());
    }

    public function test_only_the_courses_can_come_first_and_the_rest_later(): void
    {
        $users = User::query()->count();
        $this->import('--force --only-courses');

        $this->assertSame(['Privacy', 'Texas'], Course::query()->orderBy('title')->pluck('title')->all());
        $this->assertSame(1, Quiz::query()->count());
        $this->assertSame(1, CertificateDesign::query()->where('name', 'Privacy')->count());
        LessonFile::query()->each(fn (LessonFile $file) => Storage::disk('lessons')->assertExists($file->path));
        $this->assertSame([$users, 0, 0, 0], [User::query()->count(), Company::query()->count(), Enrollment::query()->count(), Certificate::query()->count()]);

        $courses = Course::query()->whereIn('title', ['Privacy', 'Texas'])->orderBy('id')->pluck('id')->all();
        $this->import();

        $this->assertSame($courses, Course::query()->whereIn('title', ['Privacy', 'Texas'])->orderBy('id')->pluck('id')->all());
        $this->assertSame(2, Company::query()->count());
        $this->assertTrue(Enrollment::query()->whereIn('course_id', $courses)->exists());
    }

    public function test_a_trial_changes_nothing(): void
    {
        $this->artisan('lms:import-moodle --dry-run')->expectsOutputToContain('Nothing was changed')->assertSuccessful();

        foreach (['companies', 'users', 'courses', 'moodle_records', 'audit_logs'] as $table) {
            $this->assertDatabaseEmpty($table);
        }

        $this->assertSame([], Storage::disk('lessons')->allFiles());
    }

    public function test_a_damaged_file_stops_everything(): void
    {
        $slide = collect(File::allFiles($this->moodle->folder.'/filedir'))->first(fn ($file): bool => sha1_file($file) === sha1(UploadedFile::fake()->image('slide-10.png', 40, 30)->getContent()));
        File::append($slide->getPathname(), 'x');

        $this->artisan('lms:import-moodle --force')->expectsOutputToContain('missing or damaged')->assertFailed();
        $this->assertDatabaseEmpty('users');
        $this->assertSame([], Storage::disk('lessons')->allFiles());
    }

    public function test_it_asks_first_and_needs_its_settings(): void
    {
        $this->artisan('lms:import-moodle')->expectsConfirmation('Make a backup of the LMS database first. Import from Moodle now?', 'no')->assertFailed();
        config(['moodle.data_path' => null]);
        $this->artisan('lms:import-moodle --force')->expectsOutputToContain('MOODLE_DATA_PATH')->assertFailed();
        $this->assertDatabaseEmpty('users');
    }

    /** @param  array<string, mixed>  $claims */
    private function welcome(array $claims = []): Testable
    {
        auth()->logout();
        session([MarketplaceSignInController::PENDING_IDENTITY => $claims + FakeMarketplace::claims(), MarketplaceSignInController::PENDING_SINCE => now()->getTimestamp()]);

        return Livewire::test('pages::onboarding');
    }

    private function marketplace(): FakeMarketplace
    {
        $marketplace = new FakeMarketplace;
        $marketplace->practices['talkehr/1011163'] = FakeMarketplace::practiceExample();

        return $marketplace;
    }

    public function test_a_linked_person_signs_in_and_finds_their_history(): void
    {
        $this->import();
        $marketplace = $this->marketplace();
        $url = $this->get(route('login'))->headers->get('Location');

        // The first time goes through the welcome page, which also asks the Marketplace about the package.
        $this->get(route('auth.marketplace.callback', $marketplace->approve($url)))->assertRedirect(route('onboarding'));
        Livewire::test('pages::onboarding')->call('confirm')->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('users', 4);
        $member = CompanyMember::query()->with(['trainingRole', 'user'])->where('has_arrived', true)->sole();
        $this->assertAuthenticatedAs($member->user);
        $this->assertSame(['np', 'partner', 'Jane Provider'], [$member->trainingRole->key, $member->role_source->value, $member->user->name]);
        $this->assertDatabaseHas('company_entitlements', ['company_id' => $member->company_id]);
        $this->get(route('certificates'))->assertOk()->assertSee('Privacy');
        $this->get(route('dashboard'))->assertOk()->assertSee('Privacy');
    }

    public function test_the_first_admin_of_a_practice_from_moodle_becomes_company_admin(): void
    {
        $this->import();
        $this->marketplace();

        $this->welcome(['partner_is_admin' => true])->call('confirm')->assertRedirect(route('dashboard'));
        $member = CompanyMember::query()->with('user')->where('has_arrived', true)->sole();
        $this->assertSame([AccessRole::CompanyAdmin], app(CompanyAccess::class)->rolesOf($member));
    }

    public function test_someone_without_a_link_takes_over_their_records_only_by_invitation(): void
    {
        $this->import();
        $this->marketplace();
        $this->welcome(['partner_is_admin' => true])->call('confirm')->assertRedirect(route('dashboard'));
        $admin = CompanyMember::query()->with(['user', 'company'])->where('has_arrived', true)->sole();
        $ann = User::query()->where('email', 'ann@example.test')->sole();
        $claims = ['sub' => '60', 'name' => 'Ann Marketplace', 'email' => 'ann@example.test', 'partner_is_admin' => false];

        // The same address proves nothing.
        $this->welcome($claims)->call('confirm')->assertNoRedirect()->assertSee(ProvisioningRefusal::InvitationNeeded->message());
        $this->assertSame(0, $ann->externalIdentities()->count());

        app(InviteMember::class)->handle($admin->company, 'Ann', 'ann@example.test', TrainingRoleKey::Provider, $admin->user);
        session([InvitationController::OPENED => Invitation::query()->sole()->id]);
        $this->welcome($claims)->call('confirm')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($ann);
        $this->assertSame('60', $ann->externalIdentities()->sole()->external_user_id);
        $this->assertSame(1, $ann->memberships()->where('has_arrived', true)->count());
        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseHas('invitations', ['status' => 'accepted', 'accepted_by_user_id' => $ann->id]);
    }

    public function test_another_person_with_the_invitation_gets_an_account_of_their_own(): void
    {
        $this->import();
        $this->marketplace();
        $this->welcome(['partner_is_admin' => true])->call('confirm');
        $admin = CompanyMember::query()->with(['user', 'company'])->where('has_arrived', true)->sole();
        app(InviteMember::class)->handle($admin->company, 'Ann', 'ann@example.test', TrainingRoleKey::Provider, $admin->user);
        session([InvitationController::OPENED => Invitation::query()->sole()->id]);

        $this->welcome(['sub' => '61', 'email' => 'other@example.test', 'partner_is_admin' => false])->call('confirm')->assertRedirect(route('dashboard'));
        $this->assertSame('other@example.test', auth()->user()->email);
        $this->assertSame(0, Certificate::query()->where('user_id', auth()->id())->count());
        $this->assertSame(0, User::query()->where('email', 'ann@example.test')->sole()->externalIdentities()->count());
    }

    public function test_the_nightly_comparison_leaves_unlinked_practices_alone(): void
    {
        $this->import();
        $plan = app(ReconciliationPlanner::class)->entitlements(new EntitlementList('snapshot', []), now());

        $this->assertSame([], $plan['changes']);
    }
}
