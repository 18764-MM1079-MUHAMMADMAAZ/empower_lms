<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\InviteMember;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Companies\Notifications\InvitationToJoin;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Actions\UploadStaff;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Models\EnrollmentBatch;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Enrollments\Services\StaffFileReader;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\TrainingRoleKey;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;
use ZipArchive;

class BulkUploadTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const HEADINGS = "Name,Email,Training role\n";

    private Company $company;

    private User $manager;

    /** @var list<int> five courses, by title */
    private array $courses;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Sleep::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Example Clinic', 'external_practice_id' => '1011163']);
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->manager = $this->member($this->company, AccessRole::CompanyManager)->user;
        $this->courses = collect(['A', 'B', 'C', 'D', 'E'])->map(fn (string $title): int => Course::factory()->create(['title' => "Course {$title}"])->id)->all();
    }

    private function page(): Testable
    {
        return Livewire::actingAs($this->manager)->test('pages::company.bulk-upload');
    }

    private function csv(string $people): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('staff.csv', self::HEADINGS.$people);
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  class-string<Xlsx|Xls>  $writer
     */
    private function workbook(array $rows, string $writer = Xlsx::class): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'staff');
        (new $writer($book))->save($path);
        $content = File::get($path);
        File::delete($path);

        return UploadedFile::fake()->createWithContent('staff.xlsx', $content);
    }

    /** @return list<array{line: int, name: string, email: string, role: string}> */
    private function read(UploadedFile $file): array
    {
        return app(StaffFileReader::class)->read($file);
    }

    private function assertRefusedFile(UploadedFile $file, string $message): void
    {
        try {
            $this->read($file);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail('The file was accepted.');
    }

    /**
     * @param  list<string>  $emails
     * @param  list<int>  $courses
     */
    private function upload(array $emails, array $courses = [], ?User $by = null, string $role = 'Provider'): EnrollmentBatch
    {
        $rows = array_map(fn (string $email, int $i): array => ['line' => $i + 2, 'name' => "Person {$i}", 'email' => $email, 'role' => $role], $emails, array_keys($emails));

        return app(UploadStaff::class)->handle($this->company, $rows, $courses, $by ?? $this->manager);
    }

    /** @return list<list<string>> the courses named in each invitation sent to this address */
    private function invitationsTo(string $email): array
    {
        return Notification::sent(new AnonymousNotifiable, InvitationToJoin::class, fn (InvitationToJoin $mail, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === $email)
            ->map(fn (InvitationToJoin $mail): array => $mail->courses)->values()->all();
    }

    public function test_an_upload_with_five_courses_sends_each_person_one_email(): void
    {
        $ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee', 'email' => 'ann@clinic.test']));
        Enrollment::factory()->for($ann, 'member')->create(['course_id' => $this->courses[0]]);

        $this->page()
            ->set('courses', array_map(strval(...), $this->courses))
            ->set('file', $this->csv("Ann Lee,ANN@clinic.test,Provider\nBen Ray,ben@clinic.test,NP\nCy Fox,cy@clinic.test,office manager\n"))
            ->call('check')->assertHasNoErrors()
            ->assertSee('The file is fine')->assertSee('Already in your practice.')->assertSee('ben@clinic.test')
            ->call('save')->assertHasNoErrors()->assertSet('rows', [])
            ->assertSee('2 invitations are on their way.')->assertSee('4 enrollments added');

        $all = ['Course A', 'Course B', 'Course C', 'Course D', 'Course E'];
        Notification::assertSentToTimes($ann->user, EnrolledInCourses::class, 1);
        Notification::assertSentTo($ann->user, EnrolledInCourses::class, fn (EnrolledInCourses $mail): bool => $mail->courses === array_slice($all, 1));
        $this->assertSame([$all], $this->invitationsTo('ben@clinic.test'));
        $this->assertSame([$all], $this->invitationsTo('cy@clinic.test'));
        Notification::assertCount(3);

        $batch = EnrollmentBatch::query()->sole();
        $this->assertSame([AssignmentSource::BulkUpload, 2, 4, 1, $this->manager->id], [$batch->source, $batch->invited, $batch->enrolled, $batch->already_enrolled, $batch->created_by]);
        $this->assertSame(4, $batch->enrollments()->where('assignment_source', 'bulk_upload')->where('company_member_id', $ann->id)->count());
        $this->assertSame(['np', 'office_manager'], Invitation::query()->with('trainingRole')->orderBy('email')->get()->pluck('trainingRole.key')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment_batch.created', 'actor_id' => $this->manager->id, 'company_id' => $this->company->id]);
    }

    public function test_the_email_lists_the_courses(): void
    {
        $this->upload(['ben@clinic.test'], [$this->courses[1], $this->courses[3]]);

        $html = (string) InvitationToJoin::for(Invitation::query()->sole(), 'token')->toMail(new AnonymousNotifiable)->render();
        $this->assertStringContainsString('Course B', $html);
        $this->assertStringContainsString('Course D', $html);
        $this->assertStringNotContainsString('Course A', $html);
    }

    public function test_an_invited_person_gets_the_courses_on_joining_without_a_second_email(): void
    {
        $marketplace = new FakeMarketplace;
        $marketplace->practices['talkehr/1011163'] = FakeMarketplace::practiceExample();
        $this->upload(['jane@practice.test'], array_slice($this->courses, 0, 3));
        Course::query()->whereKey($this->courses[2])->sole()->forceFill(['status' => CourseStatus::Archived])->save();
        // A rule names the same course: it must not be added twice.
        CourseAssignmentRule::factory()->create(['course_id' => $this->courses[0]]);
        $link = null;
        Notification::assertSentOnDemand(InvitationToJoin::class, function (InvitationToJoin $mail) use (&$link): bool {
            $link = $mail->url();

            return true;
        });

        $this->get($link)->assertOk();
        session([MarketplaceSignInController::PENDING_IDENTITY => ['partner_role' => null] + FakeMarketplace::claims(), MarketplaceSignInController::PENDING_SINCE => now()->getTimestamp()]);
        Livewire::test('pages::onboarding')->call('confirm')->assertRedirect(route('dashboard'));

        $member = CompanyMember::query()->latest('id')->first();
        $enrollments = Enrollment::query()->where('company_member_id', $member->id)->orderBy('course_id')->get();
        $this->assertSame(array_slice($this->courses, 0, 2), $enrollments->pluck('course_id')->all());
        $this->assertSame([[$this->manager->id, AssignmentSource::BulkUpload, EnrollmentBatch::query()->sole()->id]],
            $enrollments->map(fn (Enrollment $enrollment): array => [$enrollment->assigned_by, $enrollment->assignment_source, $enrollment->enrollment_batch_id])->unique()->all());
        Notification::assertNotSentTo($member->user, EnrolledInCourses::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.courses_added', 'company_id' => $this->company->id]);
    }

    public function test_the_same_upload_again_does_nothing(): void
    {
        $this->member($this->company, user: User::factory()->create(['email' => 'ann@clinic.test']));
        $this->upload(['ann@clinic.test', 'ben@clinic.test'], $this->courses);

        try {
            $this->upload(['ann@clinic.test', 'ben@clinic.test'], $this->courses);
            $this->fail('The second upload was saved.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('nothing to do', $e->getMessage());
        }

        Notification::assertCount(2);
        $this->assertDatabaseCount('enrollment_batches', 1);
    }

    public function test_more_courses_go_into_the_open_invitation(): void
    {
        app(InviteMember::class)->handle($this->company, 'Ben Ray', 'ben@clinic.test', TrainingRoleKey::OfficeManager, $this->manager);
        $old = Invitation::query()->sole()->token_hash;

        $this->upload(['ben@clinic.test'], [$this->courses[0]]);
        $batch = $this->upload(['ben@clinic.test'], [$this->courses[0], $this->courses[1]]);

        $invitation = Invitation::query()->with('trainingRole')->sole();
        $this->assertSame([[], ['Course A'], ['Course A', 'Course B']], $this->invitationsTo('ben@clinic.test'));
        $this->assertNotSame($old, $invitation->token_hash);
        $this->assertSame('office_manager', $invitation->trainingRole->key);
        $this->assertSame($batch->id, $invitation->courses->last()->pivot->enrollment_batch_id);
        $this->assertNotSame($batch->id, $invitation->courses->first()->pivot->enrollment_batch_id);
    }

    public function test_an_expired_invitation_is_sent_again(): void
    {
        $this->upload(['ben@clinic.test']);
        $this->travel(Invitation::VALID_DAYS + 1)->days();

        $this->assertSame(1, $this->upload(['ben@clinic.test'])->invited);
        $this->assertTrue(Invitation::query()->sole()->isUsable());
    }

    public function test_a_cancelled_invitation_does_not_count(): void
    {
        $this->upload(['ben@clinic.test']);
        $cancelled = Invitation::query()->sole();
        app(InviteMember::class)->cancel($cancelled, $this->manager);

        $batch = $this->upload(['ben@clinic.test'], [$this->courses[0]]);

        $this->assertSame([InvitationStatus::Cancelled, 0], [$cancelled->fresh()->status, $cancelled->courses()->count()]);
        $this->assertSame(1, Invitation::query()->where('status', InvitationStatus::Open)->sole()->courses()->count());

        // It can be cancelled at the very moment of an upload.
        $this->expectException(ModelNotFoundException::class);
        app(InviteMember::class)->addCourses($cancelled, $this->courses, $batch->id, $this->manager);
    }

    public function test_people_can_be_invited_without_courses_or_a_package(): void
    {
        CompanyEntitlement::query()->delete();

        $this->assertSame(1, $this->upload(['ben@clinic.test'])->invited);
        $this->assertSame([[]], $this->invitationsTo('ben@clinic.test'));

        $this->expectExceptionMessage('no active training package');
        $this->upload(['cy@clinic.test'], $this->courses);
    }

    public function test_the_report_names_every_problem_and_nothing_is_saved(): void
    {
        $suspended = $this->member($this->company, user: User::factory()->create(['email' => 'sue@clinic.test']));
        app(SuspendMembership::class)->handle($suspended, SuspensionReason::RemovedByCompany, by: $this->manager);
        $this->member($this->company, user: User::factory()->create(['email' => 'twin@clinic.test']));
        $this->member($this->company, user: User::factory()->create(['email' => 'twin@clinic.test']));

        $page = $this->page()
            ->set('file', $this->csv(implode("\n", [
                'Good Person,good@clinic.test,Provider',
                ',noname@clinic.test,Provider',
                'No Email,,Provider',
                'Bad Email,not-an-address,Provider',
                'Again,GOOD@clinic.test,Provider',
                'Boss,boss@clinic.test,Admin',
                '=1+1,formula@clinic.test,Provider',
                'Sue,sue@clinic.test,Provider',
                'Twin,twin@clinic.test,Provider',
            ])))
            ->call('check')->assertHasNoErrors()
            ->assertSee('8 rows need fixing')
            ->assertSee('The name is missing.')->assertSee('The email address is missing.')->assertSee('This is not a valid email address.')
            ->assertSee('Row 2 has the same email address.')->assertSee('The training role must be Provider, NP or Office Manager.')
            ->assertSee('The name is a formula.')->assertSee('This person is suspended')->assertSee('Several people in your practice')
            ->assertDontSee('Send and enroll');

        // The button is hidden, and calling the action anyway changes nothing.
        $page->call('save')->assertHasErrors('file');
        $this->assertDatabaseCount('invitations', 0);
        $this->assertDatabaseCount('enrollment_batches', 0);
        Notification::assertNothingSent();
    }

    /** @return list<string> without Livewire's notes, which hold only the name and size of a file */
    private function uploadsLeft(): array
    {
        return array_values(array_filter(FileUploadConfiguration::storage()->allFiles(), fn (string $path): bool => ! str_ends_with($path, '.json')));
    }

    public function test_the_uploaded_file_is_deleted_after_reading(): void
    {
        $page = $this->page()->set('file', $this->csv("Ben,ben@clinic.test,NP\n"));
        $this->assertCount(1, $this->uploadsLeft());
        $page->call('check')->assertHasNoErrors()->assertSet('file', null);
        $this->assertSame([], $this->uploadsLeft());

        $this->page()->set('file', $this->csv(''))->call('check')->assertHasErrors('file');
        $this->assertSame([], $this->uploadsLeft());
        $this->assertSame([], glob(config('excel.temporary_files.local_path').'/laravel-excel-*') ?: []);
    }

    public function test_a_workbook_is_read_by_its_headings(): void
    {
        $rows = $this->read($this->workbook([
            ['Phone', 'E-mail address', 'Full name', 'Training Role'],
            [123, ' ben@clinic.test ', "Ben \n Ray", 'NP'],
            [null, null, null, null],
            [null, 'cy@clinic.test', 'Cy', 'Provider'],
        ]));

        $this->assertSame([
            ['line' => 2, 'name' => 'Ben Ray', 'email' => 'ben@clinic.test', 'role' => 'NP'],
            ['line' => 4, 'name' => 'Cy', 'email' => 'cy@clinic.test', 'role' => 'Provider'],
        ], $rows);
    }

    public function test_formulas_are_not_calculated(): void
    {
        $rows = $this->read($this->workbook([['Name', 'Email', 'Role'], ['=CONCATENATE("a","b")', 'ben@clinic.test', 'NP']]));

        $this->assertStringStartsWith('=', $rows[0]['name']);
    }

    public function test_csv_files_of_excel_are_read(): void
    {
        $semicolons = UploadedFile::fake()->createWithContent('a.csv', "\u{FEFF}Name;Email;Role\r\n\"Ray; José\";ben@clinic.test;NP\r\n");
        $windows = UploadedFile::fake()->createWithContent('b.csv', mb_convert_encoding("Name,Email,Role\r\nJosé,ben@clinic.test,NP\r\n", 'CP1252', 'UTF-8'));

        $this->assertSame('Ray; José', $this->read($semicolons)[0]['name']);
        $this->assertSame('José', $this->read($windows)[0]['name']);
    }

    public function test_the_sample_file_can_be_uploaded(): void
    {
        $page = $this->page()->call('template')->assertFileDownloaded('staff-list.csv');
        $sample = base64_decode($page->effects['download']['content']);

        $this->assertSame([['line' => 2, 'name' => 'Jane Doe', 'email' => 'jane.doe@example.com', 'role' => 'Provider']], $this->read(UploadedFile::fake()->createWithContent('x.csv', $sample)));
    }

    /** @return array<string, array{string, string}> */
    public static function badText(): array
    {
        return [
            'empty' => ['', 'empty'],
            'only headings' => [self::HEADINGS, 'no people'],
            'no email column' => ["Name,Role\nBen,NP\n", 'must have the headings'],
            'email column twice' => ["Name,Email,Email,Role\nBen,a@b.test,c@d.test,NP\n", 'must have the headings'],
            'program' => ["MZ\x00\x03\x00", 'not an Excel workbook'],
            'pdf' => ["%PDF-1.7\nx", 'not an Excel workbook'],
            'broken zip' => ["PK\x03\x04broken", 'not an Excel workbook'],
        ];
    }

    #[DataProvider('badText')]
    public function test_other_files_are_refused(string $content, string $message): void
    {
        $this->assertRefusedFile(UploadedFile::fake()->createWithContent('staff.csv', $content), $message);
    }

    public function test_old_macro_and_damaged_workbooks_are_refused(): void
    {
        $rows = [['Name', 'Email', 'Role'], ['Ben', 'ben@clinic.test', 'NP']];
        $this->assertRefusedFile($this->workbook($rows, Xls::class), 'not an Excel workbook');

        $change = function (string $entry, string $content) use ($rows): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'staff');
            File::put($path, $this->workbook($rows)->getContent());
            $zip = new ZipArchive;
            $zip->open($path);
            $zip->addFromString($entry, $content);
            $zip->close();
            $file = UploadedFile::fake()->createWithContent('staff.xlsx', File::get($path));
            File::delete($path);

            return $file;
        };

        $path = tempnam(sys_get_temp_dir(), 'staff');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<document/>');
        $zip->close();
        $this->assertRefusedFile(UploadedFile::fake()->createWithContent('staff.xlsx', File::get($path)), 'not an Excel workbook');
        File::delete($path);

        $this->assertRefusedFile($change('xl/vbaProject.bin', 'x'), 'macros');
        $this->assertRefusedFile($change('xl/big.bin', str_repeat('0', 51 * 1024 * 1024)), 'too much data');
        $this->assertRefusedFile($change('xl/worksheets/sheet1.xml', '<worksheet><broken'), 'could not be read');
        $this->assertSame([], glob(config('excel.temporary_files.local_path').'/laravel-excel-*') ?: []);
    }

    public function test_size_and_number_of_people_are_limited(): void
    {
        $line = fn (int $i): string => "Person {$i},p{$i}@clinic.test,NP\n";

        $this->assertCount(500, $this->read($this->csv(implode('', array_map($line, range(1, 500))))));
        $this->assertRefusedFile($this->csv(implode('', array_map($line, range(1, 501)))), 'more than 500 people');
        $this->assertRefusedFile($this->csv(str_repeat('x', 2048 * 1024)), 'too large');

        $this->expectExceptionMessage('1 to 500 people');
        $this->upload(array_map(fn (int $i): string => "p{$i}@clinic.test", range(1, 501)));
    }

    public function test_a_far_away_cell_does_not_fill_the_memory(): void
    {
        $book = [['Name', 'Email', 'Role'], ['Ben', 'ben@clinic.test', 'NP']];
        $file = $this->workbook($book);
        $path = tempnam(sys_get_temp_dir(), 'staff');
        File::put($path, $file->getContent());
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = str_replace('</sheetData>', '<row r="1048576"><c r="XFD1048576"><v>1</v></c></row></sheetData>', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $this->assertCount(1, $this->read(UploadedFile::fake()->createWithContent('staff.xlsx', File::get($path))));
        $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
        File::delete($path);
    }

    public function test_only_managers_can_upload(): void
    {
        foreach ([null, AccessRole::OfficeManager, AccessRole::Instructor] as $role) {
            $user = $this->member($this->company, $role)->user;
            $this->actingAs($user)->get(route('company.bulk-upload'))->assertForbidden();

            try {
                $this->upload(['ben@clinic.test'], by: $user);
                $this->fail('The upload was allowed.');
            } catch (AuthorizationException) {
                $this->assertDatabaseCount('invitations', 0);
            }
        }
    }

    /** @return array<string, array{CompanyPermission}> */
    public static function neededPermissions(): array
    {
        return ['members' => [CompanyPermission::ManageMembers], 'enrollments' => [CompanyPermission::ManageEnrollments]];
    }

    #[DataProvider('neededPermissions')]
    public function test_both_permissions_are_needed(CompanyPermission $permission): void
    {
        Role::query()->where('name', AccessRole::CompanyManager->value)->sole()->revokePermissionTo($permission->value);

        $this->page()->assertForbidden();
        $this->expectException(AuthorizationException::class);
        $this->upload(['ben@clinic.test']);
    }

    public function test_courses_of_other_practices_and_drafts_are_refused(): void
    {
        $foreign = Course::factory()->for(Company::factory(), 'owner')->create();
        $draft = Course::factory()->create(['status' => CourseStatus::Draft]);

        foreach ([$foreign, $draft] as $course) {
            $this->page()->assertDontSee($course->title)
                ->set('file', $this->csv("Ben,ben@clinic.test,NP\n"))->call('check')
                ->set('courses', [(string) $this->courses[0], (string) $course->id])->call('save')->assertHasErrors('courses');
        }

        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_uploads_are_limited_per_hour(): void
    {
        foreach (range(1, 6) as $i) {
            $page = $this->page()->set('file', $this->csv("Ben,ben{$i}@clinic.test,NP\n"))->call('check')->call('save');
            $i <= 5 ? $page->assertHasNoErrors() : $page->assertHasErrors('file');
        }

        $this->assertSame(5, Invitation::query()->where('status', InvitationStatus::Open)->count());
    }

    public function test_checking_files_is_limited_per_hour(): void
    {
        $page = $this->page();

        foreach (range(1, 30) as $ignored) {
            RateLimiter::hit('bulk-check:'.auth()->id(), 3600);
        }

        $page->set('file', $this->csv("Ben,ben@clinic.test,NP\n"))->call('check')->assertHasErrors('file')->assertSet('rows', []);
        $this->assertSame([], $this->uploadsLeft());
    }
}
