<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeCourseImage;
use App\Modules\Courses\Actions\DeleteCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class CourseImageTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const array EDITS = ['turn' => 1, 'isFlipped' => true, 'isWhole' => false, 'angle' => -2.5, 'zoom' => 1.25, 'x' => 0.1, 'y' => -0.05, 'brightness' => 10, 'contrast' => 0, 'saturation' => -20];

    private Company $company;

    private User $admin;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Course::IMAGE_DISK);
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->course = Course::factory()->for($this->company, 'owner')->create();
    }

    private function editor(): Testable
    {
        return Livewire::actingAs($this->admin)->test('course-image', ['companyId' => $this->company->id, 'courseId' => $this->course->id]);
    }

    private function cut(): UploadedFile
    {
        return UploadedFile::fake()->image('picture.jpg', ChangeCourseImage::WIDTH, ChangeCourseImage::HEIGHT);
    }

    private function add(): Course
    {
        $this->editor()->set('original', UploadedFile::fake()->image('original.jpg', 1600, 1200))->set('picture', $this->cut())->call('save', self::EDITS, '')
            ->assertHasNoErrors()->assertDispatched('close-modal')->assertDispatched('course-changed')->assertSee('The image is saved.');

        return $this->course->refresh();
    }

    /** @return list<string> */
    private function files(): array
    {
        return Storage::disk(Course::IMAGE_DISK)->allFiles('course-images');
    }

    public function test_an_admin_adds_a_picture_and_can_cut_it_again(): void
    {
        $course = $this->add();
        $this->assertEquals(self::EDITS, $course->image_edits);
        $this->assertCount(2, $this->files());
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.image_changed', 'company_id' => $this->company->id, 'actor_id' => $this->admin->id]);
        [$url, $original, $basis] = [$course->imageUrl(), $course->image_original_path, $course->imageVersion('image_original_path')];

        $this->editor()->assertSee($basis)->set('picture', $this->cut())->call('save', ['zoom' => 2] + self::EDITS, $basis)->assertHasNoErrors();
        $course->refresh();
        $this->assertEquals([$original, 2], [$course->image_original_path, $course->image_edits['zoom']]);
        $this->assertNotSame($url, $course->imageUrl());
        $this->assertEqualsCanonicalizing([$original, $course->image_path], $this->files());
    }

    public function test_cutting_again_is_refused_when_the_picture_was_replaced_meanwhile(): void
    {
        $this->editor()->set('picture', $this->cut())->call('save', self::EDITS, '')->assertHasErrors('picture');
        $path = $this->add()->image_path;
        $this->editor()->set('picture', $this->cut())->call('save', self::EDITS, 'older')->assertHasErrors('picture')->assertNotDispatched('close-modal');
        $this->assertSame($path, $this->course->refresh()->image_path);
        $this->assertCount(2, $this->files());
    }

    public function test_removing_it_deletes_the_files(): void
    {
        $url = $this->add()->imageUrl();
        $this->editor()->call('remove')->assertSee('The image is removed.')->assertSee('Add image');
        $this->assertSame([null, null, null, []], [...array_values($this->course->refresh()->only(['image_path', 'image_original_path', 'image_edits'])), $this->files()]);
        $this->get($url)->assertNotFound();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badEdits(): array
    {
        return ['missing' => [[]], 'too large' => [['zoom' => 9] + self::EDITS], 'text' => [['x' => '<script>'] + self::EDITS], 'list' => [['angle' => [1]] + self::EDITS]];
    }

    /** @param  array<string, mixed>  $edits */
    #[DataProvider('badEdits')]
    public function test_only_known_edits_are_kept(array $edits): void
    {
        $this->editor()->set('original', $this->cut())->set('picture', $this->cut())->call('save', $edits, '')->assertHasErrors('picture');
        $this->assertSame([], $this->files());
        $this->add();
        $this->editor()->set('picture', $this->cut())->call('save', ['more' => 'x'] + self::EDITS, $this->course->imageVersion('image_original_path'))->assertHasNoErrors();
        $this->assertEquals(self::EDITS, $this->course->refresh()->image_edits);
    }

    public function test_only_usable_pictures_are_kept(): void
    {
        $script = UploadedFile::fake()->createWithContent('picture.jpg', '<?php echo 1;');

        foreach ([[$this->cut(), UploadedFile::fake()->image('p.jpg', 1000, 500)], [$this->cut(), $script], [$script, $this->cut()], [UploadedFile::fake()->image('o.jpg', 600, 300), $this->cut()]] as [$original, $picture]) {
            $this->editor()->set('original', $original)->set('picture', $picture)->call('save', self::EDITS, '')->assertHasErrors('picture');
        }

        $this->editor()->call('save', self::EDITS, '')->assertHasErrors('picture');
        $this->assertNull($this->course->refresh()->image_path);
        $this->assertSame([], $this->files());
    }

    public function test_learners_see_the_picture_of_their_courses_only(): void
    {
        $course = $this->add();
        [$url, $original] = [$course->imageUrl(), route('course-image.original', $course)];
        $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($original)->assertOk();
        $this->get(route('company.courses'))->assertSee($url);

        $learner = $this->member($this->company);
        $this->actingAs($learner->user)->get($url)->assertNotFound();
        $enrollment = Enrollment::factory()->for($learner, 'member')->for($course)->create();
        $this->get($url)->assertOk();
        $this->get($original)->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertSee($url);
        // Before the title, and only there.
        $html = $this->get(route('training', $enrollment))->assertOk()->assertSeeInOrder([$url, '<h1'], false)->getContent();
        $this->assertSame(1, substr_count($html, $url));
        $this->assertStringContainsString('sm:w-48', $html);
        $plain = Enrollment::factory()->for($learner, 'member')->for(Course::factory()->for($this->company, 'owner')->create())->create();
        $this->get(route('training', $plain))->assertOk()->assertDontSee('sm:w-48', false);

        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;
        session()->flush();
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->get($original)->assertNotFound();
        $this->assertThrows(fn () => app(ChangeCourseImage::class)->remove($course, $stranger), AuthorizationException::class);
        Livewire::test('course-image', ['companyId' => $this->company->id, 'courseId' => $course->id])->assertStatus(419);
    }

    public function test_the_picture_of_a_global_course_is_for_empower_to_change(): void
    {
        $this->course = Course::factory()->create(['owner_company_id' => null, 'status' => 'published']);
        $super = $this->platformAdmin();
        Livewire::actingAs($super)->test('course-image', ['courseId' => $this->course->id])->set('original', $this->cut())->set('picture', $this->cut())->call('save', self::EDITS, '')->assertHasNoErrors();
        $url = $this->course->refresh()->imageUrl();
        $this->get(route('platform.courses'))->assertOk()->assertSee($url);
        $this->get(route('platform.course', $this->course))->assertOk()->assertSee('Edit image');

        $this->actingAs($this->admin)->get($url)->assertOk();
        $this->get(route('company.course.preview', $this->course))->assertOk()->assertSee($url);
        $this->get(route('course-image.original', $this->course))->assertNotFound();
        Livewire::test('course-image', ['courseId' => $this->course->id])->assertNotFound();
        $this->course->forceFill(['is_available_by_default' => false])->save();
        $this->get($url)->assertNotFound();

        app(DeleteCourse::class)->handle($this->course, $super);
        $this->assertSame([], $this->files());
    }
}
