<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Departments\Models\Department;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Reports\Enums\ExportStatus;
use App\Modules\Reports\Jobs\BuildExport;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Services\ReportFile;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(ReportExport::DISK);
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin, User::factory()->create(['name' => 'Adam Admin']));
        $this->member($this->company, user: User::factory()->create(['name' => '=HYPERLINK("http://x")', 'email' => '+x@clinic.test']));
        $this->member($this->company, user: User::factory()->create(['name' => 'Łukasz <b>Özil</b>, Jr.']));
        $this->member(Company::factory()->create(['name' => 'Lakeside']), user: User::factory()->create(['name' => 'Zoe Stranger']));
    }

    private function export(string $format, string $report = 'people', string $person = ''): Testable
    {
        return Livewire::actingAs($this->admin->user)->test('reports', ['companyId' => $this->company->id])->set('report', $report)->set('person', $person)->call('export', $format);
    }

    private function download(): string
    {
        return $this->get(route('report-file', ReportExport::query()->latest('id')->firstOrFail()))->assertOk()->streamedContent();
    }

    public function test_the_completion_reports_become_files_with_all_their_rows(): void
    {
        foreach (['Safety', 'Privacy'] as $title) {
            Enrollment::factory()->for($this->admin, 'member')->for(Course::factory()->create(['title' => $title]))->create();
        }

        $this->export('csv', 'overview')->assertHasNoErrors();
        $this->assertStringContainsString("Person,Email,Department,Finished,Privacy,Safety\n", $csv = $this->download());
        $this->assertStringContainsString('"0 of 2","Not started","Not started"', $csv);

        $this->export('csv', 'courses')->assertHasNoErrors();
        $this->assertStringContainsString("Privacy,0%,0,0,1,1\nSafety,0%,0,0,1,1", $this->download());
        $this->assertSame([2, 3], [ReportExport::query()->latest('id')->first()->rows, ReportExport::query()->oldest('id')->first()->rows]);

        $this->export('pdf', 'overview')->assertHasNoErrors();
        $this->assertStringStartsWith('%PDF', $this->download());
    }

    public function test_a_small_file_downloads_at_once_and_a_large_one_waits_for_the_worker(): void
    {
        $page = $this->export('pdf')->assertHasNoErrors()->assertDontSee('Being made');
        $this->assertStringContainsString('report-file', str_replace('report-files', 'report-file', json_encode($page->effects['xjs'])));
        $this->assertSame(0, $this->admin->user->notifications()->count());

        Queue::fake();
        IntegrationLog::query()->insert(array_fill(0, 101, ['correlation_id' => (string) Str::uuid(), 'direction' => 'outgoing', 'operation' => 'x', 'attempt' => 1, 'http_status' => 500, 'duration_ms' => 1, 'error_code' => 'server_error', 'created_at' => now()]));
        $page = Livewire::actingAs($this->platformAdmin())->test('reports')->set('report', 'integration_errors')->call('export', 'pdf')->assertSee(['Your file is large', 'Being made']);
        $this->assertArrayNotHasKey('xjs', $page->effects);
        Queue::assertPushed(BuildExport::class, fn (BuildExport $job): bool => ! $job->isAtOnce && $job->connection === null);
    }

    public function test_a_small_file_that_fails_says_so(): void
    {
        $this->mock(ReportFile::class)->shouldReceive('write')->andThrow(new RuntimeException('secret path'));

        $this->export('csv')->assertHasErrors('export')->assertSee('The file could not be made')->assertDontSee('secret path');
        $this->assertSame(ExportStatus::Failed, ReportExport::query()->sole()->status);
    }

    public function test_a_csv_file_has_the_report_and_no_formulas(): void
    {
        $this->export('csv')->assertHasNoErrors()->assertSee('Download');
        $file = $this->download();

        $this->assertStringStartsWith("\xEF\xBB\xBFPerson,Email,\"Training role\"", $file);
        $this->assertStringContainsString('"\'=HYPERLINK(""http://x"")",\'+x@clinic.test', $file);
        $this->assertStringContainsString('"Łukasz <b>Özil</b>, Jr."', $file);
        $this->assertStringNotContainsString('Zoe', $file);
        $this->assertCount(4, explode("\n", trim($file)));
        $this->assertSame([3, ExportStatus::Ready], [ReportExport::query()->sole()->rows, ReportExport::query()->sole()->status]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported', 'actor_id' => $this->admin->user_id, 'company_id' => $this->company->id]);
    }

    public function test_an_excel_file_keeps_text_as_text_and_numbers_as_numbers(): void
    {
        $this->export('xlsx');
        $path = tempnam(sys_get_temp_dir(), 'lms');
        file_put_contents($path, $this->download());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame(['Person', '=HYPERLINK("http://x")', DataType::TYPE_STRING], [$sheet->getCell('A1')->getValue(), $sheet->getCell('A2')->getValue(), $sheet->getCell('A2')->getDataType()]);
        $this->assertSame([0, DataType::TYPE_NUMERIC], [$sheet->getCell('G2')->getValue(), $sheet->getCell('G2')->getDataType()]);
        $this->assertSame(4, $sheet->getHighestRow());
    }

    public function test_a_pdf_file_can_be_made(): void
    {
        $this->export('pdf');
        $file = $this->download();

        $this->assertStringStartsWith('%PDF-', $file);
        $this->assertStringContainsString('DejaVu', $file);
    }

    public function test_the_filters_are_used(): void
    {
        $this->export('csv', person: 'adam');
        $this->assertCount(2, explode("\n", trim($this->download())));
        $this->export('csv', person: 'nobody at all')->assertHasErrors('export');
        $this->assertSame(1, ReportExport::query()->count());
    }

    public function test_only_the_owner_can_download_and_only_with_the_right(): void
    {
        $this->export('csv');
        $url = route('report-file', ReportExport::query()->sole());

        $colleague = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->actingAs($colleague)->get($url)->assertNotFound();
        $this->actingAs($this->platformAdmin())->get($url)->assertNotFound();
        $this->actingAs($this->admin->user)->get($url)->assertOk()->assertDownload('people-'.now()->format('Y-m-d').'.csv')->assertHeader('Cache-Control', 'no-store, private');

        app(SuspendMembership::class)->handle($this->admin, SuspensionReason::RemovedByCompany);
        $this->get($url)->assertNotFound();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_a_right_that_ended_while_the_job_waited_makes_no_file(): void
    {
        Queue::fake();
        $this->export('csv')->assertSee('Being made');
        $export = ReportExport::query()->sole();
        Queue::assertPushedOn('exports', BuildExport::class);
        app(SuspendMembership::class)->handle($this->admin, SuspensionReason::RemovedByCompany);

        $this->assertThrows(fn () => app()->call([new BuildExport($export->id), 'handle']));
        (new BuildExport($export->id))->failed(new RuntimeException);
        $this->assertSame([ExportStatus::Failed, null], [$export->refresh()->status, $export->path]);
        Storage::disk(ReportExport::DISK)->assertDirectoryEmpty('/');
    }

    public function test_only_a_few_files_are_made_at_once(): void
    {
        Queue::fake();

        foreach (range(1, 3) as $i) {
            $this->export('csv')->assertHasNoErrors();
        }

        $this->export('csv')->assertHasErrors('export');
        Queue::assertPushed(BuildExport::class, 3);
        $this->travel(61)->minutes();
        $this->export('csv')->assertHasNoErrors();
    }

    public function test_a_pdf_with_too_many_rows_is_refused(): void
    {
        IntegrationLog::query()->insert(array_fill(0, 501, ['correlation_id' => (string) Str::uuid(), 'direction' => 'outgoing', 'operation' => 'x', 'attempt' => 1, 'http_status' => 500, 'duration_ms' => 1, 'error_code' => 'server_error', 'created_at' => now()]));
        $page = Livewire::actingAs($this->platformAdmin())->test('reports')->set('report', 'integration_errors');

        $page->call('export', 'pdf')->assertHasErrors('export')->assertSee('at most 500 rows');
        $page->call('export', 'csv')->assertHasNoErrors();
        $this->assertSame([501, null], [ReportExport::query()->sole()->rows, ReportExport::query()->sole()->company_id]);
        $page->call('export', 'exe')->assertNotFound();
    }

    public function test_files_are_removed_after_three_days(): void
    {
        $this->export('csv');
        $export = ReportExport::query()->sole();
        Storage::disk(ReportExport::DISK)->assertExists($export->path);

        $this->travel(3)->days();
        $this->get(route('report-file', $export))->assertNotFound();
        $this->artisan('model:prune', ['--model' => [ReportExport::class]]);
        Storage::disk(ReportExport::DISK)->assertMissing($export->path);
        $this->assertModelMissing($export);
    }

    public function test_a_file_closes_when_the_reader_may_see_fewer_people(): void
    {
        $department = Department::factory()->for($this->company)->create();
        $other = Department::factory()->for($this->company)->create();
        $manage = fn (Department $which) => DB::table('department_managers')->insert(['company_id' => $this->company->id, 'department_id' => $which->id, 'company_member_id' => $this->admin->id]);
        $department->members()->attach($this->admin->id, ['company_id' => $this->company->id]);
        $manage($department);
        $this->export('csv');
        $whole = ReportExport::query()->sole();

        // Still a department manager, so the report itself stays open.
        $this->member($this->company, AccessRole::CompanyAdmin);
        app(ChangeAccessRole::class)->revoke($this->admin, AccessRole::CompanyAdmin, by: null);
        $this->get(route('report-file', $whole))->assertNotFound();

        $this->export('csv')->assertSee('No longer available')->assertSee('Download');
        $part = ReportExport::query()->latest('id')->firstOrFail();
        $this->assertSame([$department->id], $part->department_ids);
        $manage($other);
        $this->get(route('report-file', $part))->assertOk();
        DB::table('department_managers')->where('department_id', $department->id)->delete();
        $this->get(route('report-file', $part))->assertNotFound();
    }

    public function test_text_that_opens_a_new_cell_in_other_countries_is_no_formula(): void
    {
        User::query()->where('name', 'like', '=HYPER%')->update(['name' => 'Ann; =1+1;"=2+2"']);
        $this->export('csv');

        $this->assertStringContainsString("\"Ann; '=1+1;\"\"'=2+2\"\"\"", $this->download());
    }
}
