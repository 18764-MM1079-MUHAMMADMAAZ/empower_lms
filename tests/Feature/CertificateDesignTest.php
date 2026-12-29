<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Certificates\Actions\ManageCertificateDesign;
use App\Modules\Certificates\Data\CertificateLayout;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Certificates\Models\CertificateDesignVersion;
use App\Modules\Certificates\Models\CertificateSetting;
use App\Modules\Certificates\Services\CertificatePdf;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class CertificateDesignTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $admin;

    private ManageCertificateDesign $manage;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lessons');
        $this->seed(ReferenceDataSeeder::class);
        $this->admin = $this->platformAdmin();
        $this->manage = app(ManageCertificateDesign::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        CompanyEntitlement::factory()->for($this->company)->create();
    }

    private function editor(CertificateDesign $design): Testable
    {
        return Livewire::actingAs($this->admin)->test('pages::platform.certificate', ['design' => $design->id]);
    }

    private function finish(Course $course, ?CompanyMember $member = null): Certificate
    {
        $member ??= $this->member($this->company, user: User::factory()->create(['name' => 'Ann {course} <b>']));
        $lesson = $course->lessons()->first() ?? Lesson::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        $enrollment = Enrollment::factory()->for($member, 'member')->for($course)->create();
        app(RecordLesson::class)->complete($member->user, $this->company, $enrollment->id, $lesson->id);

        return Certificate::query()->where('enrollment_id', $enrollment->id)->sole();
    }

    public function test_an_admin_creates_a_design_and_edits_it(): void
    {
        Livewire::actingAs($this->admin)->test('pages::platform.certificates')->call('create')->assertHasErrors('name')
            ->set('name', ' Compliance ')->call('create')->assertHasNoErrors()->assertRedirect(route('platform.certificate', $design = CertificateDesign::query()->sole()));
        $this->assertSame('Compliance', $design->name);
        Livewire::test('pages::platform.certificates')->set('name', 'compliance')->call('create')->assertHasErrors('name');

        $this->get(route('platform.certificate', $design))->assertOk()->assertSee('Compliance');
        $page = $this->editor($design);
        $page->set('elements.0.text', 'Well done')->set('elements.0.x', '30.24')->set('paper', 'a4')
            ->set('background', UploadedFile::fake()->image('b.jpg', 60, 40))->call('save')->assertHasNoErrors()->assertDispatched('design-saved');

        $version = $design->currentVersion()->sole();
        $this->assertSame([2, 'a4', 'Well done', 'image/jpeg'], [$version->version, $version->layout()->paper, $version->layout()->elements[0]['text'], $version->background_mime]);
        $this->assertEquals(30.2, $version->layout()->elements[0]['x']);
        Storage::disk('lessons')->assertExists($version->background_path);
        $this->get(route('platform.certificate.background', $version))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Nothing changed: no new version. A new name alone is no new look either.
        $page->call('save')->assertHasNoErrors()->set('name', 'Compliance 2')->call('save')->assertHasNoErrors();
        $this->assertSame(2, $design->versions()->count());
        $this->assertSame('Compliance 2', $design->fresh()->name);

        // Another text keeps the picture, and removing the picture keeps the file for the older version.
        $page->set('elements.0.text', 'Again')->call('save');
        $this->assertSame($version->background_path, $design->currentVersion()->sole()->background_path);
        $page->set('withoutBackground', true)->call('save');
        $this->assertNull($design->currentVersion()->sole()->background_path);
        Storage::disk('lessons')->assertExists($version->background_path);
        $this->get(route('platform.certificate.background', $design->currentVersion()->sole()))->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 1 + 1 + 1 + 1 + 1 + 1);
    }

    public function test_the_preview_shows_what_is_not_saved_yet(): void
    {
        $design = $this->manage->create('Compliance', $this->admin);

        $this->editor($design)->set('elements.0.text', 'New')->set('background', UploadedFile::fake()->image('b.png', 60, 40))
            ->call('preview')->assertHasNoErrors()->assertFileDownloaded('Certificate preview.pdf');
        $this->assertSame(1, $design->versions()->count());
        $this->editor($design)->set('elements.0.size', 900)->call('preview')->assertHasErrors('elements.0.size')->assertNoFileDownloaded();
    }

    public function test_wrong_designs_are_refused(): void
    {
        $design = $this->manage->create('Compliance', $this->admin);

        foreach (['elements.0.x' => -1, 'elements.0.width' => '', 'elements.0.color' => 'red;position:fixed', 'elements.0.font' => "x';", 'elements.0.align' => 'top', 'elements.0.text' => ' ', 'paper' => 'a3', 'elements' => []] as $field => $value) {
            $this->editor($design)->set($field, $value)->call('save')->assertHasErrors($field);
        }

        $this->editor($design)->set('elements.1.x', 400)->call('save')->assertSee('left position of text 2');
        $this->editor($design)->set('elements', array_fill(0, 41, CertificateLayout::starter()->elements[0]))->call('save')->assertHasErrors('elements');
        $this->assertSame(1, $design->versions()->count());
    }

    public function test_only_real_pictures_become_a_background(): void
    {
        $design = $this->manage->create('Compliance', $this->admin);
        $php = UploadedFile::fake()->createWithContent('b.jpg', '<?php echo 1;');
        $svg = UploadedFile::fake()->createWithContent('b.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>');

        foreach ([$php, $svg, UploadedFile::fake()->image('b.gif', 5, 5), UploadedFile::fake()->image('b.jpg', 5, 5)->size(5200)] as $file) {
            $this->editor($design)->set('background', $file)->assertHasErrors('background')->assertSet('background', null)->assertDispatched('background-refused');
        }

        try {
            $this->manage->save($design, $design->currentVersion->id, 'Compliance', CertificateLayout::starter(), $php, $this->admin);
            $this->fail('It was accepted.');
        } catch (ValidationException) {
            $this->assertSame([], Storage::disk('lessons')->allFiles('certificate-backgrounds'));
        }
    }

    public function test_a_change_by_someone_else_is_not_overwritten(): void
    {
        $design = $this->manage->create('Compliance', $this->admin);
        $page = $this->editor($design);
        $this->editor($design)->set('elements.0.text', 'Mine')->call('save')->assertHasNoErrors();

        $page->set('elements.0.text', 'Late')->set('background', UploadedFile::fake()->image('b.jpg'))->call('save')->assertHasErrors('name');
        $this->assertSame('Mine', $design->currentVersion()->sole()->layout()->elements[0]['text']);
        $this->assertSame([], Storage::disk('lessons')->allFiles('certificate-backgrounds'));
    }

    public function test_certificates_get_the_design_of_the_course_or_the_standard_one(): void
    {
        $own = $this->manage->create('Own', $this->admin);
        $standard = $this->manage->create('Standard', $this->admin);
        $course = Course::factory()->create(['title' => 'Privacy']);

        $this->assertSame(['v1', null], array_values($this->finish(Course::factory()->create())->only(['design', 'certificate_design_version_id'])));

        Livewire::actingAs($this->admin)->test('pages::platform.certificates')->set('standard', (string) $standard->id)->call('saveSettings')->assertHasNoErrors();
        Livewire::test('course-editor', ['courseId' => $course->id])->assertSee('Certificate design')->set('design', (string) $own->id)->call('save')->assertHasNoErrors();
        $this->assertSame($own->id, $course->fresh()->certificate_design_id);

        $this->assertSame($standard->id, $this->finish(Course::factory()->create())->designVersion->certificate_design_id);
        $issued = $this->finish($course->fresh());
        $this->assertSame(['custom', $own->id], [$issued->design, $issued->designVersion->certificate_design_id]);

        // A newer version is for new certificates only.
        $this->editor($own)->set('elements.0.text', 'Newer')->call('save');
        $this->assertSame(1, $issued->fresh()->designVersion->version);
        $this->assertSame(2, $this->finish($course->fresh())->designVersion->version);

        // An archived design gives way to the standard one, and that to the one that is built in.
        Livewire::test('pages::platform.certificates')->call('archive', $own->id, true);
        $this->assertSame($standard->id, $this->finish($course->fresh())->designVersion->certificate_design_id);
        Livewire::test('course-editor', ['courseId' => $course->id])->set('title', 'Renamed')->call('save')->assertHasNoErrors();
        Livewire::test('course-editor', ['courseId' => Course::factory()->create()->id])->set('design', (string) $own->id)->call('save')->assertHasErrors('design');
        Livewire::test('pages::platform.certificates')->set('standard', (string) $own->id)->call('saveSettings')->assertHasErrors('standard')
            ->call('archive', $standard->id, true)->assertHasNoErrors();
        $this->assertSame('v1', $this->finish($course->fresh())->design);
        Livewire::test('pages::platform.certificates')->call('archive', $own->id, false);
        $this->assertSame($own->id, $this->finish($course->fresh())->designVersion->certificate_design_id);
        $this->assertSame('custom', $issued->fresh()->design);
    }

    public function test_a_certificate_is_drawn_with_its_design(): void
    {
        $layout = CertificateLayout::from(['paper' => 'a4', 'orientation' => 'landscape', 'elements' => [
            [...CertificateLayout::starter()->elements[0], 'text' => "{name}\n{course} {practice} {number} {other}", 'font' => 'times'],
        ]]);
        $design = $this->manage->create('Compliance', null, $layout, UploadedFile::fake()->image('b.jpg', 60, 40));
        $certificate = $this->finish(Course::factory()->create(['title' => 'Privacy', 'certificate_design_id' => $design->id]));

        $seen = [];
        view()->composer('certificates.custom', function ($view) use (&$seen): void {
            $seen = $view->getData();
        });
        $pdf = $this->actingAs($certificate->user)->get(route('certificate.download', $certificate))->assertOk()->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
        $this->assertMatchesRegularExpression('/MediaBox \[0\.000 0\.000 841\.890 595\.280\]/', $pdf);
        // A name that looks like a field stays a name, and nothing in it is taken for HTML.
        $this->assertSame("Ann {course} <b>\nPrivacy Riverside {$certificate->number} {other}", $seen['elements'][0]['text']);
        $this->assertSame('Times-Roman', $seen['elements'][0]['family']);
        $this->assertStringContainsString('Ann {course} &lt;b&gt;<br />', view('certificates.custom', $seen)->render());

        // Times has no such letters.
        $polish = $this->finish(Course::factory()->create(['certificate_design_id' => $design->id]), $this->member($this->company, user: User::factory()->create(['name' => 'Łukasz'])));
        app(CertificatePdf::class)->make($polish);
        $this->assertSame('DejaVu Serif', $seen['elements'][0]['family']);
    }

    public function test_the_page_decides_who_can_check_certificates(): void
    {
        $certificate = $this->finish(Course::factory()->create());
        $this->get(route('certificate.verify', $certificate->number))->assertOk();

        Livewire::actingAs($this->admin)->test('pages::platform.certificates')->assertSet('public', true)->set('public', false)->call('saveSettings')->assertHasNoErrors();
        auth()->logout();
        $this->get(route('certificate.verify', $certificate->number))->assertRedirect(route('login'));

        Livewire::actingAs($this->admin)->test('pages::platform.certificates')->assertSet('public', false)->set('public', true)->call('saveSettings')->call('saveSettings');
        auth()->logout();
        $this->get(route('certificate.verify', $certificate->number))->assertOk();
        $this->assertDatabaseCount('certificate_settings', 1);
        $this->assertSame(2, CertificateSetting::query()->getConnection()->table('audit_logs')->where('action', AuditAction::CertificateSettingsChanged)->count());
    }

    public function test_only_platform_admins_reach_the_designs(): void
    {
        $design = $this->manage->create('Compliance', $this->admin, null, UploadedFile::fake()->image('b.jpg'));
        $version = $design->currentVersion()->sole();
        $practiceAdmin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->actingAs($practiceAdmin);

        foreach ([route('platform.certificates'), route('platform.certificate', $design), route('platform.certificate.background', $version)] as $url) {
            $this->get($url)->assertNotFound();
        }

        Livewire::test('pages::platform.certificates')->assertNotFound();
        Livewire::test('pages::platform.certificate', ['design' => $design->id])->assertNotFound();

        foreach ([fn () => $this->manage->create('X', $practiceAdmin), fn () => $this->manage->save($design, $version->id, 'X', CertificateLayout::starter(), null, $practiceAdmin), fn () => $this->manage->archive($design, true, $practiceAdmin), fn () => $this->manage->changeSettings(false, null, $practiceAdmin)] as $change) {
            try {
                $change();
                $this->fail('It was allowed.');
            } catch (AuthorizationException) {
                $this->assertSame(['Compliance', null], [$design->fresh()->name, $design->fresh()->archived_at]);
            }
        }
    }

    public function test_losing_the_role_stops_an_open_page(): void
    {
        $design = $this->manage->create('Compliance', $this->admin);
        $page = $this->editor($design);
        $list = Livewire::test('pages::platform.certificates');
        $this->admin->externalIdentities()->update(['is_staff' => false]);

        $page->call('save')->assertNotFound();
        $list->call('saveSettings')->assertNotFound();
    }

    public function test_a_version_never_changes(): void
    {
        $version = $this->manage->create('Compliance', $this->admin)->currentVersion()->sole();

        foreach ([fn (CertificateDesignVersion $v) => $v->forceFill(['version' => 9])->save(), fn (CertificateDesignVersion $v) => $v->delete()] as $change) {
            try {
                $change($version);
                $this->fail('It was changed.');
            } catch (LogicException) {
                $this->assertDatabaseHas('certificate_design_versions', ['id' => $version->id, 'version' => 1]);
            }
        }
    }
}
