<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeAvailability;
use App\Modules\Courses\Actions\ManageContent;
use App\Modules\Courses\Data\LessonDraft;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Roles\Enums\AccessRole;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;
use ZipArchive;

class CourseContentTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08mdat";

    private const PDF = "%PDF-1.4\n%%EOF\n";

    private Company $company;

    private User $admin;

    private Course $course;

    private CourseSection $section;

    private ManageContent $content;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lessons');
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->course = Course::factory()->for($this->company, 'owner')->create(['status' => CourseStatus::Draft]);
        $this->section = CourseSection::factory()->for($this->course)->create(['title' => 'Basics']);
        $this->content = app(ManageContent::class);
    }

    private function upload(string $content, string $name = 'file'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /** @param  list<string>  $parts */
    private function office(array $parts): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lms');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach (['[Content_Types].xml', ...$parts] as $part) {
            $zip->addFromString($part, '<x/>');
        }

        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function add(LessonType $type, ?string $file = null, string $name = 'file', ?CourseSection $section = null, ?User $by = null): Lesson
    {
        return $this->content->saveLesson($section ?? $this->section, null, new LessonDraft($type, 'Lesson', body: '<p>Hello</p>', videoUrl: 'https://vimeo.com/76979871', file: $file === null ? null : $this->upload($file, $name)), $by ?? $this->admin);
    }

    /** @param  class-string<\Throwable>  $exception */
    private function assertStopped(string $exception, Closure $change): void
    {
        try {
            $change();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exception, $e);

            return;
        }

        $this->fail('The change was allowed.');
    }

    /** @return list<string> */
    private function files(): array
    {
        return Storage::disk('lessons')->allFiles();
    }

    public function test_an_admin_builds_a_course_on_the_page(): void
    {
        $page = Livewire::actingAs($this->admin)->test('course-content', ['companyId' => $this->company->id, 'courseId' => $this->course->id])
            ->set('newSection', ' More ')->call('addSection')->assertHasNoErrors()
            ->call('newLesson', $this->section->id)->set('lessonTitle', 'Welcome')->call('saveLesson')->assertHasErrors('body')
            ->set('body', '<p>Hello</p><script>alert(1)</script>')->call('saveLesson')->assertHasNoErrors()->assertSet('isEditing', false)
            ->call('newLesson', $this->section->id)->set(['lessonTitle' => 'Clip', 'type' => 'video_link', 'videoUrl' => 'https://example.com/v'])->call('saveLesson')->assertHasErrors('videoUrl')
            ->set('videoUrl', 'https://youtu.be/dQw4w9WgXcQ')->call('saveLesson')->assertHasNoErrors()
            ->call('newLesson', $this->section->id)->set(['lessonTitle' => 'Policy', 'type' => 'pdf', 'required' => false])->call('saveLesson')->assertHasErrors('file')
            ->set('file', 'not-an-upload')->call('saveLesson')->assertHasErrors('file')
            ->set('file', $this->upload(self::PDF, 'Policy 2027.pdf'))->call('saveLesson')->assertHasNoErrors()
            ->assertSeeInOrder(['Basics', 'Welcome', 'Clip', 'Policy', 'Policy 2027.pdf', 'optional', 'More']);

        $this->assertSame([[1, '<p>Hello</p>'], [2, null], [3, null]], Lesson::query()->orderBy('id')->get()->map(fn (Lesson $lesson) => [$lesson->position, $lesson->body])->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.content_changed', 'company_id' => $this->company->id, 'actor_id' => $this->admin->id]);

        $second = $this->course->sections()->where('title', 'More')->sole();
        $clip = Lesson::query()->where('title', 'Clip')->sole();
        $page->call('editLesson', $clip->id)->assertSet('videoUrl', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ')
            ->set(['lessonTitle' => 'Film', 'section' => (string) $second->id, 'type' => 'text'])->call('saveLesson')->assertHasNoErrors()
            ->call('rename', $second->id)->set('sectionTitle', 'Later')->call('saveSection')->assertHasNoErrors();
        $clip->refresh();
        $this->assertSame(['Film', $second->id, 1, LessonType::VideoLink, 'Later'], [$clip->title, $clip->course_section_id, $clip->position, $clip->type, $second->fresh()->title]);

        $this->get(route('company.course', $this->course))->assertOk()->assertSee('Later');
        $this->get(route('company.course.preview', $this->course))->assertOk()
            ->assertSee('<p>Hello</p>', false)->assertDontSee('alert(1)', false)
            ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee(route('lesson-file', LessonFile::query()->sole()), false);
    }

    public function test_the_lesson_form_opens_in_its_own_section(): void
    {
        $second = $this->content->addSection($this->course, 'Second', $this->admin);

        $page = Livewire::actingAs($this->admin)->test('course-content', ['companyId' => $this->company->id, 'courseId' => $this->course->id])
            ->call('newLesson', $this->section->id)->assertSeeInOrder(['Basics', 'What kind of lesson is it?', 'Second'])
            // It stays where it is when the lesson shall go to another section.
            ->set(['section' => (string) $second->id, 'type' => 'video_link'])->assertSeeInOrder(['What kind of lesson is it?', 'Address of the video', 'Move section Second up'])
            ->set(['lessonTitle' => 'Clip', 'videoUrl' => 'https://youtu.be/dQw4w9WgXcQ'])->call('saveLesson')->assertHasNoErrors()->assertDispatched('course-changed');
        $this->assertSame(1, $second->lessons()->count());

        $page->call('editLesson', $second->lessons()->sole()->id)->assertSeeInOrder(['Second', 'Edit lesson'])->assertDontSee('What kind of lesson is it?');
    }

    public function test_order_changes_one_step_at_a_time(): void
    {
        $second = $this->content->addSection($this->course, 'Second', $this->admin);
        [$a, $b, $c] = [$this->add(LessonType::Text), $this->add(LessonType::Text), $this->add(LessonType::Text)];
        $order = fn (): array => $this->section->lessons()->pluck('id')->all();

        $this->content->moveLesson($c, -1, $this->admin);
        $this->assertSame([$a->id, $c->id, $b->id], $order());
        $this->content->moveLesson($a, -1, $this->admin);
        $this->content->moveLesson($b, 1, $this->admin);
        $this->assertSame([$a->id, $c->id, $b->id], $order());
        $this->content->moveLesson($a, 5, $this->admin);
        $this->assertSame([$c->id, $a->id, $b->id], $order());

        $this->content->moveSection($second, -1, $this->admin);
        $this->assertSame([$second->id, $this->section->id], $this->course->sections()->pluck('id')->all());
    }

    public function test_only_the_owner_changes_content(): void
    {
        $lesson = $this->add(LessonType::Text);
        $globalSection = CourseSection::factory()->create();
        $manager = $this->member($this->company, AccessRole::Learner)->user;
        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;

        foreach ([[$this->section, $lesson, $manager], [$this->section, $lesson, $stranger], [$globalSection, Lesson::factory()->for($globalSection, 'section')->create(), $this->admin]] as [$section, $item, $by]) {
            foreach ([
                fn () => $this->content->addSection($section->course()->sole(), 'New', $by),
                fn () => $this->content->renameSection($section, 'New', $by),
                fn () => $this->content->moveSection($section, 1, $by),
                fn () => $this->content->removeSection($section, $by),
                fn () => $this->add(LessonType::Pdf, self::PDF, section: $section, by: $by),
                // Refused before the file is looked at, so the answer is not about the file.
                fn () => $this->add(LessonType::Pdf, 'no PDF', section: $section, by: $by),
                fn () => $this->content->moveLesson($item, 1, $by),
                fn () => $this->content->removeLesson($item, $by),
            ] as $change) {
                $this->assertStopped(AuthorizationException::class, $change);
            }
        }

        $this->assertSame([], $this->files());
        $this->assertDatabaseCount('lessons', 2);
    }

    public function test_a_lesson_never_moves_to_another_course(): void
    {
        $lesson = $this->add(LessonType::Text);
        $other = CourseSection::factory()->for(Course::factory()->for($this->company, 'owner'))->create();

        $this->assertStopped(ModelNotFoundException::class, fn () => $this->content->saveLesson($other, $lesson, new LessonDraft(LessonType::Text, 'X', body: 'x'), $this->admin));
        Livewire::actingAs($this->admin)->test('course-content', ['companyId' => $this->company->id, 'courseId' => $this->course->id])
            ->call('newLesson', $other->id)->assertNotFound();
        $this->assertSame($this->section->id, $lesson->fresh()->course_section_id);
    }

    public function test_removed_content_stays_in_the_records(): void
    {
        $lesson = $this->add(LessonType::Pdf, self::PDF);
        $last = $this->add(LessonType::Text);
        $this->course->forceFill(['status' => CourseStatus::Published])->save();
        $this->assertStopped(ValidationException::class, fn () => $this->content->removeSection($this->section, $this->admin));

        $this->content->removeLesson($lesson, $this->admin);
        $this->assertStopped(ValidationException::class, fn () => $this->content->removeLesson($last, $this->admin));
        $this->assertSoftDeleted($lesson);
        $this->assertCount(1, $this->files());
        $this->actingAs($this->admin)->get(route('lesson-file', LessonFile::query()->sole()))->assertNotFound();

        $this->course->forceFill(['status' => CourseStatus::Archived])->save();
        $this->content->removeLesson($last, $this->admin);
        $this->content->removeSection($this->section, $this->admin);
        $this->assertSoftDeleted($this->section);
    }

    public function test_a_file_is_what_its_content_says(): void
    {
        $word = $this->office(['word/document.xml']);

        foreach ([
            [LessonType::Video, self::MP4, 'mp4', 'video/mp4'],
            [LessonType::Pdf, self::PDF, 'pdf', 'application/pdf'],
            [LessonType::Document, $word, 'docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            [LessonType::Document, $this->office(['xl/workbook.xml']), 'xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            [LessonType::Document, $this->office(['ppt/presentation.xml']), 'pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        ] as [$type, $content, $extension, $mime]) {
            $file = $this->add($type, $content, 'My file.exe')->file()->sole();
            $this->assertSame(["My file.{$extension}", $mime, strlen($content), hash('sha256', $content)], [$file->original_name, $file->mime, $file->size, $file->checksum]);
            $this->assertMatchesRegularExpression('~\A\d{4}/\d{2}/[A-Za-z0-9]{40}\.'.$extension.'\z~', $file->path);
            $this->assertSame($content, Storage::disk('lessons')->get($file->path));
        }

        $before = $this->files();

        foreach ([
            [LessonType::Video, self::PDF, 'a.mp4'],
            [LessonType::Pdf, 'MZ program', 'a.pdf'],
            [LessonType::Pdf, '<html><script>alert(1)</script></html>', 'a.pdf'],
            [LessonType::Document, self::PDF, 'a.docx'],
            [LessonType::Document, $this->office(['other.xml']), 'a.docx'],
            [LessonType::Document, $this->office(['word/document.xml', 'word/vbaProject.bin']), 'a.docx'],
            [LessonType::Document, $this->office(['word/document.xml', 'word/setup.EXE']), 'a.docx'],
        ] as [$type, $content, $name]) {
            $this->assertStopped(ValidationException::class, fn () => $this->add($type, $content, $name));
        }

        config(['courses.max_document_mb' => 0]);
        $this->assertStopped(ValidationException::class, fn () => $this->add(LessonType::Pdf, self::PDF));
        $this->assertSame($before, $this->files());
        $this->assertDatabaseCount('lessons', 5);
    }

    public function test_a_new_file_replaces_the_old_one(): void
    {
        $lesson = $this->add(LessonType::Pdf, self::PDF);
        $old = $lesson->file()->sole();
        $this->content->saveLesson($this->section, $lesson, new LessonDraft(LessonType::Pdf, 'Renamed'), $this->admin);
        $this->assertSame([$old->path], $this->files());

        $this->content->saveLesson($this->section, $lesson, new LessonDraft(LessonType::Pdf, 'Renamed', file: $this->upload(self::PDF.'2')), $this->admin);
        $new = $lesson->file()->sole();
        $this->assertNotSame($old->path, $new->path);
        $this->assertSame([$new->path], $this->files());
    }

    public function test_a_change_that_fails_leaves_no_file(): void
    {
        $this->section->delete();

        $this->assertStopped(ModelNotFoundException::class, fn () => $this->add(LessonType::Pdf, self::PDF));
        $this->assertSame([], $this->files());
    }

    public function test_files_open_only_for_those_who_may_preview(): void
    {
        $file = $this->add(LessonType::Video, self::MP4, 'Clip.mp4')->file()->sole();
        $url = route('lesson-file', $file);
        $this->get($url)->assertRedirect(route('login'));

        foreach ([$this->member($this->company)->user, $this->member($this->company, AccessRole::Learner)->user, $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user, $this->platformAdmin()] as $user) {
            $this->actingAs($user)->get($url)->assertNotFound();
            $this->app['session']->flush();
        }

        $response = $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $part = $this->get($url, ['Range' => 'bytes=4-7'])->assertStatus(206);
        $this->assertSame('ftyp', $part->streamedContent());

        $document = $this->add(LessonType::Document, $this->office(['word/document.xml']), 'Plan é.docx')->file()->sole();
        $this->assertStringStartsWith('attachment', $this->get(route('lesson-file', $document))->assertOk()->headers->get('Content-Disposition'));
    }

    public function test_files_belong_to_the_open_practice(): void
    {
        $file = $this->add(LessonType::Pdf, self::PDF)->file()->sole();
        $other = Company::factory()->create();
        $this->member($other, AccessRole::CompanyAdmin, $this->admin);

        $this->actingAs($this->admin)->withSession(['company_id' => $other->id])->get(route('lesson-file', $file))->assertNotFound();
        $this->withSession(['company_id' => $this->company->id])->get(route('lesson-file', $file))->assertOk();
    }

    public function test_a_company_admin_previews_a_global_course_only_while_it_is_available(): void
    {
        $platformAdmin = $this->platformAdmin();
        $global = Course::factory()->create();
        $file = $this->add(LessonType::Pdf, self::PDF, section: CourseSection::factory()->for($global)->create(), by: $platformAdmin)->file()->sole();
        $urls = [route('company.course.preview', $global), route('lesson-file', $file)];
        $this->actingAs($this->admin);
        $expect = fn (int $status) => array_map(fn (string $url) => $this->get($url)->assertStatus($status), $urls);

        $expect(404);
        CompanyEntitlement::factory()->for($this->company)->create();
        $expect(200);
        app(ChangeAvailability::class)->setFor($global, $this->company, false, null, null, $platformAdmin);
        $expect(404);

        $this->actingAs($platformAdmin)->get(route('platform.course.preview', $global))->assertOk();
        $this->get(route('lesson-file', $file))->assertOk();
        $this->get(route('platform.course.preview', $this->course))->assertNotFound();
    }

    public function test_pages_embed_only_approved_players(): void
    {
        $policy = $this->get(route('home'))->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com;", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
    }

    public function test_the_database_keeps_a_lesson_in_its_course(): void
    {
        $this->expectExceptionMessage('foreign key constraint fails');

        Lesson::factory()->for($this->section, 'section')->create(['course_id' => Course::factory()->create()->id]);
    }
}
