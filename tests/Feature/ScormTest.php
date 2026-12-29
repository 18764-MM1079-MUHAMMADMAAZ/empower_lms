<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Actions\DeleteCourse;
use App\Modules\Courses\Actions\ManageContent;
use App\Modules\Courses\Data\LessonDraft;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Scorm\Actions\SaveState;
use App\Modules\Scorm\Models\ScormPackage;
use App\Modules\Scorm\Models\ScormState;
use App\Modules\Scorm\Services\PackageLink;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsPackages;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class ScormTest extends TestCase
{
    use BuildsPackages, CreatesMembers, RefreshDatabase;

    private const string CONTENT = 'https://content.test';

    private Company $company;

    private User $admin;

    private CompanyMember $ann;

    private CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lessons');
        config(['app.url' => 'http://localhost', 'courses.content_url' => self::CONTENT]);
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->ann = $this->member($this->company);
        $this->section = CourseSection::factory()->for(Course::factory()->for($this->company, 'owner'))->create();
    }

    private function lesson(?UploadedFile $file = null, ?Lesson $lesson = null): Lesson
    {
        return app(ManageContent::class)->saveLesson($this->section, $lesson, new LessonDraft(LessonType::Scorm, 'Ready-made', file: $file ?? $this->package()), $this->admin);
    }

    private function enrollment(?CompanyMember $member = null): Enrollment
    {
        return Enrollment::factory()->for($member ?? $this->ann, 'member')->for($this->section->course)->create();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function report(Enrollment $enrollment, Lesson $lesson, array $state = [], ?string $checksum = null): bool
    {
        return app(SaveState::class)->handle($this->ann->user, $this->company, $enrollment->id, $lesson->id, $checksum ?? $lesson->package()->sole()->checksum,
            ['completion' => 'incomplete', 'success' => 'unknown', 'score' => null, 'location' => '', 'suspend_data' => '', 'seconds' => 5, ...$state]);
    }

    private function link(ScormPackage $package): string
    {
        return app(PackageLink::class)->to($package, 'http://localhost');
    }

    public function test_a_package_is_uploaded_played_and_finishes_the_course(): void
    {
        $this->actingAs($this->admin);
        Livewire::test('course-content', ['companyId' => $this->company->id, 'courseId' => $this->section->course_id])->call('newLesson', $this->section->id)->assertSee('SCORM package (ZIP)')
            ->set(['type' => 'scorm', 'lessonTitle' => 'Ready-made'])->call('saveLesson')->assertHasErrors('file')
            ->set('file', $this->package())->call('saveLesson')->assertHasNoErrors()->assertSee('course.zip');
        $lesson = Lesson::query()->sole();
        $package = $lesson->package()->sole();
        $this->assertSame(['1.2', 'content/index.html', '?lang=en'], [$package->version, $package->launch_path, $package->launch_query]);

        $enrollment = $this->enrollment();
        $this->actingAs($this->ann->user)->get(route('training.lesson', [$enrollment, $lesson]))->assertOk()->assertSee(self::CONTENT.'/package/', false)->assertDontSee('Mark as done')
            ->assertHeader('Content-Security-Policy', "frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com ".self::CONTENT."; frame-ancestors 'self'; object-src 'none'; base-uri 'self'");
        $this->assertThrows(fn () => app(RecordLesson::class)->complete($this->ann->user, $this->company, $enrollment->id, $lesson->id), ValidationException::class);

        $page = Livewire::test('play-package', ['enrollmentId' => $enrollment->id, 'lessonId' => $lesson->id]);
        $state = ['completion' => 'incomplete', 'success' => 'unknown', 'score' => null, 'location' => 'page 3', 'suspend_data' => 'a=1', 'seconds' => 60];
        $page->call('save', $state)->assertHasNoErrors()->assertNotDispatched('package-finished');
        Livewire::test('play-package', ['enrollmentId' => $enrollment->id, 'lessonId' => $lesson->id])->assertViewHas('start', fn (array $start): bool => [$start['isResumed'], $start['location'], $start['suspendData'], $start['seconds']] === [true, 'page 3', 'a=1', 60]);
        $page->call('save', [...$state, 'score' => 101])->assertHasErrors('score');
        $page->call('save', [...$state, 'completion' => 'completed', 'success' => 'passed', 'score' => 92.5])->assertHasNoErrors()->assertDispatched('package-finished');
        $this->assertSame(EnrollmentStatus::Completed, $enrollment->refresh()->status);

        // Looking back does not change the result.
        $page->call('save', [...$state, 'success' => 'failed', 'score' => 10, 'location' => 'page 1'])->assertHasNoErrors();
        $kept = ScormState::query()->sole();
        $this->assertSame([92, 'passed', 'page 1'], [$kept->score, $kept->success, $kept->location]);
    }

    public function test_the_player_and_its_files_need_a_signed_address_on_their_own_host(): void
    {
        $package = $this->lesson($this->package(['content/old.html' => "caf\xE9", 'readme.docx' => 'x']))->package()->sole();
        $url = $this->link($package);
        $this->assertStringStartsWith(self::CONTENT.'/package/', $url);

        $this->get($url)->assertOk()->assertSee('LMSInitialize')->assertHeaderMissing('Set-Cookie')->assertHeaderContains('Content-Security-Policy', "frame-ancestors 'self' http://localhost;");
        $this->get("{$url}/files/content/index.html?lang=en")->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')->assertHeaderMissing('Set-Cookie');
        $this->get("{$url}/files/content/old.html")->assertHeader('Content-Type', 'text/html; charset=windows-1252');

        foreach (['readme.docx', 'content/missing.html', 'content/../imsmanifest.xml', '%2e%2e/%2e%2e/x.xml', 'content', ''] as $path) {
            $this->get("{$url}/files/{$path}")->assertNotFound();
        }

        // Not on the LMS, and nothing of the LMS there.
        $path = str_replace(self::CONTENT, '', $url);
        $this->get("http://localhost{$path}")->assertNotFound();
        $this->get("http://localhost{$path}/files/content/index.html")->assertNotFound();
        $this->get(self::CONTENT.'/')->assertNotFound();
        $this->actingAs($this->admin)->get(self::CONTENT.'/dashboard')->assertNotFound();

        $this->get($url.'x')->assertNotFound();
        $this->get(self::CONTENT.'/package/abc')->assertNotFound();
        $this->travel(9)->hours();
        $this->get($url)->assertNotFound();
    }

    public function test_without_a_host_of_its_own_there_are_no_packages(): void
    {
        $lesson = $this->lesson();

        foreach ([null, 'http://localhost:8080', 'content.test', 'javascript:alert(1)'] as $address) {
            config(['courses.content_url' => $address]);
            $this->assertNotContains(LessonType::Scorm, LessonType::offered());
            $this->assertThrows(fn () => $this->lesson(), ValidationException::class);
        }

        $this->actingAs($this->ann->user)->get(route('training.lesson', [$this->enrollment(), $lesson]))->assertOk()->assertSee('This lesson cannot be played right now');
        $this->get('/package/abc')->assertNotFound();
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function badPackages(): array
    {
        $part = fn (string $id): string => "<item identifier=\"{$id}\" identifierref=\"R1\"/>";

        return [
            'no manifest' => [['index.html' => 'x'], 'imsmanifest.xml is missing'],
            'a way out of the folder' => [['../../evil.html' => 'x'], 'names that are not allowed'],
            'a way out for Windows' => [['..\\evil.html' => 'x'], 'names that are not allowed'],
            'an absolute path' => [['C:/evil.html' => 'x'], 'names that are not allowed'],
            'a PHP file' => [['content/shell.php' => 'x'], 'contains programs'],
            'a server setting' => [['.htaccess' => 'x'], 'contains programs'],
            'entities' => [['imsmanifest.xml' => '<!DOCTYPE m [<!ENTITY a SYSTEM "file:///etc/passwd">]><m>&a;</m>'], 'cannot be read'],
            'broken XML' => [['imsmanifest.xml' => '<manifest>'], 'cannot be read'],
            'two parts' => [['imsmanifest.xml' => ['items' => $part('A').$part('B')]], 'has 2 separate parts'],
            'nothing that reports' => [['imsmanifest.xml' => ['items' => $part('A'), 'resources' => '<resource identifier="R1" adlcp:scormtype="asset" href="content/index.html"/>']], 'does not tell the LMS'],
            'another website' => [['imsmanifest.xml' => ['items' => $part('A'), 'resources' => '<resource identifier="R1" adlcp:scormtype="sco" href="https://example.com/a.html"/>']], 'another website'],
            'a first page that is missing' => [['imsmanifest.xml' => ['items' => $part('A'), 'resources' => '<resource identifier="R1" adlcp:scormtype="sco" href="content/other.html"/>']], 'first page of this package is missing'],
        ];
    }

    /** @param  array<string, string|array<string, string>>  $files */
    #[DataProvider('badPackages')]
    public function test_a_bad_package_is_refused_and_leaves_nothing(array $files, string $message): void
    {
        $files = array_map(fn (string|array $content): string => is_array($content) ? $this->manifest(...$content) : $content, $files);
        $file = isset($files['index.html']) ? $this->zip($files) : $this->package($files);

        try {
            $this->lesson($file);
            $this->fail('It was accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertDatabaseCount('lessons', 0);
        $this->assertSame([], Storage::disk('lessons')->allFiles());
    }

    public function test_size_is_limited_before_and_after_unpacking(): void
    {
        config(['courses.max_package_mb' => 1]);
        $this->assertThrows(fn () => $this->lesson($this->package(['a.txt' => random_bytes(1200 * 1024)])), ValidationException::class, 'The file is too large. The limit is 1 MB.');
        // Small as a zip file, large when it is opened.
        $this->assertThrows(fn () => $this->lesson($this->package(['a.txt' => str_repeat('0', 2 * 1024 * 1024), 'b.txt' => str_repeat('0', 2 * 1024 * 1024)])), ValidationException::class, 'The content of this package is too large.');
        $this->assertThrows(fn () => $this->lesson(UploadedFile::fake()->createWithContent('a.zip', 'not a zip')), ValidationException::class, 'This is not a zip file.');
        $this->assertSame([], Storage::disk('lessons')->allFiles());
    }

    public function test_manifests_of_different_makers_are_understood(): void
    {
        $sequencing = '<sequencing><objectives><primaryObjective satisfiedByMeasure="true"><minNormalizedMeasure>0.8</minNormalizedMeasure></primaryObjective></objectives></sequencing>';
        $package = $this->lesson($this->package(item: $sequencing, version: '2004 3rd Edition'))->package()->sole();
        $this->assertSame(['2004', 80.0], [$package->version, $package->passing_score]);

        // The whole folder in the zip file, a folder by xml:base, a space in the name, and parameters.
        $items = '<item identifier="I0"><title>Chapter</title><item identifier="I1" identifierref="R1" parameters="?a=1"><adlcp:masteryscore>70</adlcp:masteryscore><adlcp:datafromlms>x=1</adlcp:datafromlms></item></item>';
        $manifest = $this->manifest($items, '<resource identifier="R1" xml:base="con%20tent/" adlcp:scormType="sco" href="./start.htm#top"/>');
        $package = $this->lesson($this->zip(['My course/imsmanifest.xml' => $manifest, 'My course/con tent/start.htm' => 'x']))->package()->sole();
        $this->assertSame(['1.2', 70.0, 'x=1', 'con%20tent/start.htm#top?a=1'], [$package->version, $package->passing_score, $package->launch_data, $package->launchUrl()]);
        $this->get($this->link($package).'/files/con%20tent/start.htm')->assertOk();
    }

    public function test_a_failed_test_does_not_finish_the_lesson_and_the_makers_score_decides(): void
    {
        $lesson = $this->lesson($this->package(item: '<adlcp:masteryscore>80</adlcp:masteryscore>'));
        $enrollment = $this->enrollment();

        $this->assertFalse($this->report($enrollment, $lesson, ['completion' => 'completed', 'success' => 'failed']));
        $this->assertFalse($this->report($enrollment, $lesson, ['completion' => 'completed', 'success' => 'passed', 'score' => 79.9]));
        $this->assertSame(['failed', 79], [($state = ScormState::query()->sole())->success, $state->score]);
        $this->assertFalse($this->report($enrollment, $lesson, ['score' => 100]));
        $this->assertTrue($this->report($enrollment, $lesson, ['completion' => 'completed', 'score' => 80]));
    }

    public function test_only_learners_of_the_open_course_can_report(): void
    {
        $lesson = $this->lesson();
        $theirs = $this->enrollment($this->member($this->company));
        $this->assertThrows(fn () => $this->report($theirs, $lesson, ['completion' => 'completed']));
        $this->actingAs($this->ann->user);
        Livewire::test('play-package', ['enrollmentId' => $theirs->id, 'lessonId' => $lesson->id])->assertNotFound();
        Livewire::test('play-package', ['lessonId' => $lesson->id])->assertNotFound();

        $mine = $this->enrollment();
        $this->assertThrows(fn () => $this->report($mine, $lesson, ['completion' => 'completed'], str_repeat('0', 64)), ValidationException::class);
        $mine->forceFill(['status' => EnrollmentStatus::Suspended])->save();
        $this->assertThrows(fn () => $this->report($mine, $lesson, ['completion' => 'completed']), ValidationException::class);
        $this->assertDatabaseCount('scorm_states', 0);

        // An admin looks at it, and nothing is saved.
        $this->actingAs($this->admin)->get(route('company.course.preview', $this->section->course))->assertOk()->assertSee('In a preview nothing is saved');
        Livewire::test('play-package', ['lessonId' => $lesson->id])->call('save', ['completion' => 'completed'])->assertHasNoErrors();
        $this->assertDatabaseCount('scorm_states', 0);
    }

    public function test_a_new_file_replaces_the_old_one_and_begins_anew(): void
    {
        $lesson = $this->lesson();
        $enrollment = $this->enrollment();
        $this->report($enrollment, $lesson, ['location' => 'page 3']);
        $old = $lesson->package()->sole();
        $link = $this->link($old);

        $this->lesson($this->package(['content/index.html' => '<h1>Second edition</h1>']), $lesson);
        $new = $lesson->package()->sole();
        $this->assertSame([], Storage::disk('lessons')->allFiles($old->folder));
        $this->get($link)->assertNotFound();
        $this->get($this->link($new).'/files/content/index.html')->assertOk();
        $this->actingAs($this->ann->user);
        Livewire::test('play-package', ['enrollmentId' => $enrollment->id, 'lessonId' => $lesson->id])->assertViewHas('start', fn (array $start): bool => ! $start['isResumed'] && $start['location'] === '');
    }

    public function test_deleting_a_course_deletes_its_packages(): void
    {
        $admin = $this->platformAdmin();
        $section = CourseSection::factory()->for(Course::factory())->create();
        app(ManageContent::class)->saveLesson($section, null, new LessonDraft(LessonType::Scorm, 'Ready-made', file: $this->package()), $admin);
        $this->assertNotSame([], Storage::disk('lessons')->allFiles());
        app(DeleteCourse::class)->handle($section->course, $admin);
        $this->assertDatabaseCount('scorm_packages', 0);
        $this->assertSame([], Storage::disk('lessons')->allFiles());
    }
}
