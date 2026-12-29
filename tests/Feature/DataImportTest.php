<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Integrations\Moodle\Actions\RunImport;
use App\Modules\Integrations\Moodle\Actions\StartImport;
use App\Modules\Integrations\Moodle\Data\ExportFormat;
use App\Modules\Integrations\Moodle\Enums\ImportStatus;
use App\Modules\Integrations\Moodle\Models\MoodleExportFile;
use App\Modules\Integrations\Moodle\Models\MoodleImport;
use App\Modules\Integrations\Moodle\Services\BackgroundProcess;
use App\Modules\Integrations\Moodle\Services\ExportReader;
use App\Modules\Integrations\Moodle\Services\ExportTool;
use App\Modules\Integrations\Moodle\Services\ImportLock;
use App\Modules\Roles\Enums\AccessRole;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMoodle;
use Tests\TestCase;
use ZipArchive;

class DataImportTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private FakeMoodle $moodle;

    private User $admin;

    /** @var list<list<string>> */
    private array $started = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lessons');
        Storage::fake('local');
        $this->seed(ReferenceDataSeeder::class);
        $this->mock(BackgroundProcess::class, fn (MockInterface $mock) => $mock->shouldReceive('start')->andReturnUsing(function (array $arguments): void {
            $this->started[] = $arguments;
        }));
        $this->admin = $this->platformAdmin();
        $this->actingAs($this->admin);

        $this->moodle = new FakeMoodle;
        $company = $this->moodle->add('company', ['name' => 'Riverside', 'code' => 'TEHR-77']);
        $this->moodle->add('company_users', ['companyid' => $company, 'userid' => $this->moodle->user('Zoë')]);
        $course = $this->moodle->add('course', ['fullname' => 'Texas rules', 'visible' => 1]);
        $module = $this->moodle->activity($course, 'resource', ['name' => 'Rules']);
        $this->moodle->file($module, 'mod_resource', UploadedFile::fake()->createWithContent('rules.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"));
    }

    protected function tearDown(): void
    {
        $this->moodle->remove();

        parent::tearDown();
    }

    /** What the export tool makes, from the fake Moodle. */
    private function export(?Closure $change = null): UploadedFile
    {
        $path = $this->moodle->folder.'/export-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $rows = $files = [];

        foreach (ExportFormat::TABLES as $table => $columns) {
            $all = DB::connection('moodle')->table($table)->orderBy('id')->get(['id', ...array_map(fn (string $column): string => rtrim($column, '*'), $columns)]);
            $zip->addFromString("tables/{$table}.jsonl", $all->map(fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE)."\n")->implode(''));
            $rows[$table] = $all->count();
            $files = $table === 'files' ? $all->pluck('contenthash')->unique()->all() : $files;
        }

        foreach ($files as $hash) {
            $place = 'filedir/'.substr($hash, 0, 2).'/'.substr($hash, 2, 2).'/'.$hash;
            $zip->addFile($this->moodle->folder.'/'.$place, $place);
        }

        $manifest = ['format' => ExportFormat::NAME, 'version' => ExportFormat::VERSION, 'created_at' => '2026-12-29T07:00:00Z', 'site' => 'https://moodle.test', 'facts' => ['Practices' => 1, 'Practices with a Marketplace code' => 0], 'rows' => $rows, 'files' => count($files)];
        $manifest = $change === null ? $manifest : $change($zip, $manifest) ?? $manifest;
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->close();

        return new UploadedFile($path, 'moodle.zip', test: true);
    }

    private function upload(?Closure $change = null): Testable
    {
        return Livewire::test('pages::platform.import')->set('exportFile', UploadedFile::fake()->createWithContent('moodle.zip', $this->export($change)->getContent()));
    }

    private function runImport(MoodleImport $import): MoodleImport
    {
        $this->artisan('lms:run-moodle-import', ['import' => $import->id])->assertSuccessful();

        return $import->refresh();
    }

    public function test_an_export_file_is_tried_and_then_imported(): void
    {
        $page = $this->upload()->assertHasNoErrors()->assertSee(['moodle.zip', 'https://moodle.test', 'Dec 29, 2026 02:00', 'Some practices have no Marketplace code']);
        // From here on only the file counts.
        config(['database.connections.moodle.database' => '/nowhere', 'moodle.data_path' => null]);
        DB::purge('moodle');

        $page->call('start', true)->assertHasNoErrors()->assertSee('Trial run in progress');
        $trial = MoodleImport::query()->sole();
        $this->assertSame([['lms:run-moodle-import', (string) $trial->id]], $this->started);
        $this->assertSame(ImportStatus::Completed, $this->runImport($trial)->status);
        $this->assertSame([1, 1, 1], [$trial->counts['Practices'], $trial->counts['People'], $trial->counts['Lessons']]);
        $this->assertDatabaseCount('companies', 0);
        $page->call('$refresh')->assertSee(['Would be imported', 'This was a trial', 'Practices']);

        $page->call('start', false)->assertHasErrors('import');
        $page->set('hasBackup', true)->call('start', false)->assertHasNoErrors();
        $import = $this->runImport(MoodleImport::query()->latest('id')->first());
        $this->assertSame([ImportStatus::Completed, $trial->counts], [$import->status, $import->counts]);
        $this->assertSame('77', Company::query()->where('name', 'Riverside')->sole()->external_practice_id);
        $this->assertDatabaseHas('users', ['name' => 'Zoë Moodle']);
        $this->assertSame(['The import is done', 'The trial run is done'], $this->admin->notifications()->get()->pluck('data.title')->sort()->values()->all());

        // The settings are as before, and nothing unpacked is left.
        $this->assertSame('/nowhere', config('database.connections.moodle.database'));
        $this->assertSame([], Storage::disk('local')->directories('moodle-work'));
    }

    public function test_the_live_connection_is_checked_tried_and_imported(): void
    {
        config(['database.connections.moodle.host' => 'moodle.test', 'database.connections.moodle.username' => 'reader', 'database.connections.moodle.password' => 'hush-hush']);

        $page = Livewire::test('pages::platform.import')->set('source', 'connection')->call('check')
            ->assertSee(['Moodle can be read', 'Practices with a Marketplace code'])->assertDontSee('hush-hush');
        $page->call('start', false)->assertHasErrors('import')->call('start', true)->assertHasNoErrors();
        $this->runImport(MoodleImport::query()->sole());
        $page->set('hasBackup', true)->call('start', false)->assertHasNoErrors();
        $this->runImport(MoodleImport::query()->latest('id')->first());
        $this->assertDatabaseCount('companies', 1);

        // An old trial says nothing about today.
        $this->travel(25)->hours();
        $page->set('hasBackup', true)->call('start', false)->assertHasErrors('import');

        config(['moodle.data_path' => $this->moodle->folder.'/missing']);
        $page->call('check')->assertSee('cannot open the folder')->assertDontSee('Moodle can be read');
        config(['moodle.data_path' => null]);
        $page->call('check')->assertSee('MOODLE_DATA_PATH')->call('start', true)->assertHasErrors('import');
    }

    public function test_only_a_genuine_complete_export_is_accepted(): void
    {
        $refused = [
            'not made by the export tool' => fn (ZipArchive $zip, array $manifest): array => ['format' => 'other'] + $manifest,
            'another version' => fn (ZipArchive $zip, array $manifest): array => ['version' => 99] + $manifest,
            'does not belong' => function (ZipArchive $zip): void {
                $zip->addFromString('../../public/shell.php', '<?php');
            },
            'something that does not belong' => function (ZipArchive $zip): void {
                $zip->addFromString('tables/config.jsonl', '{}');
            },
            'not complete' => fn (ZipArchive $zip, array $manifest): array => ['files' => 5] + $manifest,
        ];

        foreach ($refused as $message => $change) {
            $this->upload($change)->assertHasErrors('exportFile')->assertSee($message);
        }

        Livewire::test('pages::platform.import')->set('exportFile', UploadedFile::fake()->createWithContent('moodle.zip', 'no zip'))->assertHasErrors('exportFile');
        Livewire::test('pages::platform.import')->set('exportFile', UploadedFile::fake()->createWithContent('dump.sql', 'drop table users'))->assertHasErrors('exportFile');
        $this->assertDatabaseCount('moodle_export_files', 0);
        Storage::disk('local')->assertDirectoryEmpty('moodle-exports');
    }

    public function test_a_damaged_export_imports_nothing(): void
    {
        $damages = [
            'is damaged' => fn (ZipArchive $zip) => $zip->addFromString('tables/user.jsonl', '{"id":1,"password":"x"}'."\n"),
            'rows instead of' => fn (ZipArchive $zip) => $zip->addFromString('tables/company.jsonl', ''),
            'missing or damaged' => function (ZipArchive $zip): void {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    if (str_starts_with($zip->getNameIndex($i), 'filedir/')) {
                        $zip->addFromString($zip->getNameIndex($i), 'another content');
                    }
                }
            },
        ];

        foreach ($damages as $message => $damage) {
            $this->upload(function (ZipArchive $zip) use ($damage): void {
                $damage($zip);
            })->assertHasNoErrors();
            $import = $this->runImport(app(StartImport::class)->handle($this->admin, MoodleExportFile::query()->sole(), isTrial: true));
            $this->assertSame(ImportStatus::Failed, $import->status);
            $this->assertStringContainsString($message, $import->problem);
            Livewire::test('pages::platform.import')->assertSee('Nothing was imported')->assertDontSee('Would be imported');
        }

        $this->assertDatabaseCount('companies', 0);
        $this->assertSame([], Storage::disk('local')->directories('moodle-work'));
    }

    public function test_there_is_one_import_at_a_time_and_one_that_died_is_closed(): void
    {
        $this->upload();
        $file = MoodleExportFile::query()->sole();
        $import = app(StartImport::class)->handle($this->admin, $file, isTrial: true);
        $this->assertThrows(fn () => app(StartImport::class)->handle($this->admin, $file, isTrial: true), ValidationException::class);
        Livewire::test('pages::platform.import')->assertSee('Trial run in progress')->call('deleteFile')->assertHasErrors('exportFile');

        // While its process lives, it stays; the lock belongs to another connection.
        $import->forceFill(['status' => ImportStatus::Running])->save();
        $this->mock(ImportLock::class, fn (MockInterface $mock) => $mock->shouldReceive('isHeld')->andReturn(true));
        app(RunImport::class)->closeBrokenOff();
        $this->assertSame(ImportStatus::Running, $import->refresh()->status);

        $this->app->forgetInstance(ImportLock::class);
        $this->app->offsetUnset(ImportLock::class);
        Livewire::test('pages::platform.import')->assertSee('broken off');
        $this->assertSame(ImportStatus::Failed, $import->refresh()->status);

        $waiting = app(StartImport::class)->handle($this->admin, $file, isTrial: true);
        Livewire::test('pages::platform.import')->assertSee('Trial run in progress');
        $this->travel(2)->minutes();
        Livewire::test('pages::platform.import')->assertSee('could not be started');
        // Should its process come after all, it does nothing.
        $this->assertSame(ImportStatus::Failed, $this->runImport($waiting)->status);
    }

    public function test_only_platform_admins_get_here(): void
    {
        $this->upload();
        $file = MoodleExportFile::query()->sole();
        // Open since before the rights were taken away.
        $pages = array_map(fn (): Testable => Livewire::test('pages::platform.import'), range(0, 2));
        $manager = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;
        $this->actingAs($manager);

        $this->get(route('platform.import'))->assertNotFound();
        $this->get(route('platform.import.tool'))->assertNotFound();
        $pages[0]->call('start', true)->assertNotFound();
        $pages[1]->call('deleteFile')->assertNotFound();
        $pages[2]->call('check')->assertNotFound();
        $this->assertThrows(fn () => app(StartImport::class)->handle($manager, $file, true), AuthorizationException::class);
        $this->assertDatabaseCount('moodle_imports', 0);
    }

    public function test_the_export_tool_can_be_downloaded_and_takes_no_passwords(): void
    {
        $script = $this->get(route('platform.import.tool'))->assertOk()->assertDownload(ExportTool::FILE_NAME)->streamedContent();

        token_get_all($script, TOKEN_PARSE);
        $this->assertDoesNotMatchRegularExpression('/__[A-Z]+__\'/', str_replace('__FILE__', '', $script));
        $this->assertStringContainsString('local_iomad_track', $script);
        $this->assertSame([], array_values(preg_grep('/password|secret|token/i', array_merge(...array_values(ExportFormat::TABLES)))));
    }

    public function test_the_file_goes_when_it_is_replaced_deleted_or_old(): void
    {
        $this->upload();
        $first = MoodleExportFile::query()->sole();
        $page = $this->upload();
        $second = MoodleExportFile::query()->sole();
        Storage::disk('local')->assertMissing($first->path)->assertExists($second->path);

        $page->call('deleteFile')->assertDontSee('moodle.zip');
        Storage::disk('local')->assertMissing($second->path);

        $this->upload();
        $third = MoodleExportFile::query()->sole();
        $this->travel(MoodleExportFile::DAYS + 1)->days();
        $this->artisan('model:prune', ['--model' => [MoodleExportFile::class]]);
        $this->assertDatabaseCount('moodle_export_files', 0);
        Storage::disk('local')->assertMissing($third->path);

        // Unpacked data that a process which died has left behind goes too.
        Storage::disk('local')->put('moodle-work/dead/moodle.sqlite', 'x');
        touch(Storage::disk('local')->path('moodle-work/dead'), now()->subDays(2)->getTimestamp());
        Storage::disk('local')->put('moodle-work/alive/moodle.sqlite', 'x');
        touch(Storage::disk('local')->path('moodle-work/alive'), now()->getTimestamp());
        app(ExportReader::class)->sweep();
        $this->assertSame(['moodle-work/alive'], Storage::disk('local')->directories('moodle-work'));
    }

    public function test_the_command_takes_an_export_file_too(): void
    {
        $file = $this->export()->getRealPath();
        config(['database.connections.moodle.database' => null]);

        $this->artisan('lms:import-moodle', ['--file' => $file, '--force' => true])->expectsOutputToContain('Practices')->assertSuccessful();
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('moodle_imports', 0);
    }
}
