<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Actions\DeleteCourse;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Actions\EnrollMembers;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Paths\Models\PathMember;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class LearningPathTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    private CompanyMember $ann;

    /** @var array<string, Course> */
    private array $courses;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));

        foreach (['Alpha', 'Bravo', 'Charlie'] as $title) {
            $this->courses[$title] = Course::factory()->create(['title' => $title]);
        }
    }

    private function path(string ...$titles): LearningPath
    {
        return LearningPath::factory()->through(...array_map(fn (string $title): Course => $this->courses[$title], $titles))->create();
    }

    private function enroll(LearningPath ...$paths): void
    {
        app(EnrollMembers::class)->handle($this->company, [$this->ann->id], [], false, $this->admin, pathIds: array_map(fn (LearningPath $path): int => $path->id, $paths));
    }

    /** @return array<string, string> why Ann cannot open a course, by its title */
    private function closed(): array
    {
        $enrollments = Enrollment::query()->with('course')->where('company_member_id', $this->ann->id)->get();
        $closed = app(CourseEntry::class)->closed($this->ann->user, $this->company, $enrollments);

        return $enrollments->filter(fn (Enrollment $enrollment): bool => isset($closed[$enrollment->id]))->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->course->title => $closed[$enrollment->id]])->sortKeys()->all();
    }

    private function finish(string $title): void
    {
        Enrollment::query()->where('course_id', $this->courses[$title]->id)->update(['status' => EnrollmentStatus::Completed, 'completed_at' => now()]);
    }

    public function test_people_get_all_courses_and_take_them_in_order(): void
    {
        $this->enroll($this->path('Bravo', 'Alpha', 'Charlie'));
        $this->assertDatabaseCount('enrollments', 3);
        Notification::assertSentToTimes($this->ann->user, EnrolledInCourses::class, 1);
        $this->assertSame(['Alpha' => 'Finish first: Bravo.', 'Charlie' => 'Finish first: Bravo.'], $this->closed());

        // The server refuses it too.
        $lesson = Lesson::factory()->for(CourseSection::factory()->for($this->courses['Alpha']), 'section')->create();
        $alpha = Enrollment::query()->where('course_id', $this->courses['Alpha']->id)->sole();
        $this->assertThrows(fn () => app(RecordLesson::class)->complete($this->ann->user, $this->company, $alpha->id, $lesson->id), ValidationException::class);

        $this->finish('Bravo');
        $this->assertSame(['Charlie' => 'Finish first: Alpha.'], $this->closed());
        $this->actingAs($this->ann->user)->get(route('dashboard'))->assertSee('1 of 3 finished')->assertSeeInOrder(['Bravo', 'Alpha', 'Charlie']);
        app(RecordLesson::class)->complete($this->ann->user, $this->company, $alpha->id, $lesson->id);
        $this->assertSame([], $this->closed());
    }

    public function test_nothing_waits_for_ever(): void
    {
        // Two paths that contradict each other: the first one counts.
        $this->enroll($first = $this->path('Alpha', 'Bravo'));
        $this->enroll($this->path('Bravo', 'Alpha', 'Charlie'));
        $this->assertSame(['Bravo', 'Charlie'], array_keys($this->closed()));

        // A required course goes before the path.
        DB::table('course_prerequisites')->insert(['course_id' => $this->courses['Alpha']->id, 'required_course_id' => $this->courses['Bravo']->id]);
        $this->assertSame(['Alpha', 'Charlie'], array_keys($this->closed()));
        DB::table('course_prerequisites')->delete();

        // Nobody can take an archived course, so nobody waits for it.
        $this->courses['Alpha']->forceFill(['status' => CourseStatus::Archived])->save();
        $this->assertSame(['Alpha' => 'This course is not available at the moment.', 'Charlie' => 'Finish first: Bravo.'], $this->closed());

        LearningPath::query()->update(['status' => CourseStatus::Archived]);
        $this->assertSame(['Alpha'], array_keys($this->closed()));
    }

    public function test_a_course_to_repeat_does_not_close_the_later_ones(): void
    {
        $this->enroll($this->path('Alpha', 'Bravo'));
        $this->finish('Alpha');
        Enrollment::factory()->for($this->ann, 'member')->for($this->courses['Alpha'])->create(['cycle' => 2]);
        $this->assertSame([], $this->closed());
    }

    public function test_only_courses_that_the_practice_can_use_are_given(): void
    {
        $this->courses['Bravo']->forceFill(['is_available_by_default' => false])->save();
        $this->enroll($this->path('Alpha', 'Bravo'));
        $this->assertSame(['Alpha'], Enrollment::query()->with('course')->get()->pluck('course.title')->all());

        $foreign = LearningPath::factory()->for(Company::factory(), 'owner')->through($this->courses['Alpha'], $this->courses['Charlie'])->create();
        $draft = LearningPath::factory()->through($this->courses['Charlie'])->create(['status' => CourseStatus::Draft]);

        foreach ([$foreign, $draft, $this->path('Bravo')] as $path) {
            $this->assertThrows(fn () => $this->enroll($path), ValidationException::class);
        }
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_an_admin_enrolls_in_a_path_and_takes_someone_off(): void
    {
        $path = $this->path('Alpha', 'Bravo');
        $this->actingAs($this->admin);
        Livewire::test('pages::company.enrollments')->set('people', [(string) $this->ann->id])->call('enroll')->assertHasErrors('courses')
            ->set('paths', [(string) $path->id])->call('enroll')->assertHasNoErrors()->assertSee('2 enrollments added.');

        $page = Livewire::test('pages::company.path', ['path' => $path])->assertSee(['Ann Lee', '0 of 2']);
        $page->call('leave', PathMember::query()->sole()->id)->assertSee('Nobody yet');
        $this->assertSame([], $this->closed());
        $this->assertDatabaseCount('enrollments', 2);

        // Again: no new course, but the order.
        Livewire::test('pages::company.enrollments')->set(['people' => [(string) $this->ann->id], 'paths' => [(string) $path->id]])->call('enroll')->assertHasNoErrors()->assertSee('with no new courses');
        $this->assertSame(['Bravo'], array_keys($this->closed()));
        Livewire::test('pages::company.enrollments')->set(['people' => [(string) $this->ann->id], 'paths' => [(string) $path->id]])->call('enroll')->assertHasErrors('people');
    }

    public function test_a_practice_makes_its_own_path(): void
    {
        $this->actingAs($this->admin);
        Livewire::test('learning-paths', ['companyId' => $this->company->id])->set('title', 'New staff')->call('create')->assertRedirect();
        $path = LearningPath::query()->sole();
        $hidden = Course::factory()->for(Company::factory(), 'owner')->create();

        $editor = Livewire::test('path-editor', ['companyId' => $this->company->id, 'pathId' => $path->id])->call('publish')->assertHasErrors('status')
            ->set('course', (string) $hidden->id)->call('addCourse')->assertHasErrors('course');

        foreach (['Alpha', 'Bravo', 'Charlie'] as $title) {
            $editor->set('course', (string) $this->courses[$title]->id)->call('addCourse')->assertHasNoErrors();
        }

        $editor->call('moveUp', $this->courses['Charlie']->id)->call('moveUp', $this->courses['Alpha']->id)->call('removeCourse', $this->courses['Bravo']->id)->call('publish')->assertHasNoErrors()
            ->call('removeCourse', $this->courses['Alpha']->id)->assertHasErrors('course');
        $this->assertSame(['Alpha', 'Charlie'], $path->courses()->pluck('title')->all());
        $this->assertSame(CourseStatus::Published, $path->refresh()->status);

        $this->enroll($path);
        $editor->call('delete')->assertHasErrors('status');
        $this->assertNotNull(app(DeleteCourse::class)->obstacle($this->courses['Alpha']));
        PathMember::query()->delete();
        $editor->call('delete')->assertRedirect(route('company.paths'));
        $this->assertDatabaseCount('learning_path_courses', 0);
    }

    public function test_nobody_reaches_the_path_of_someone_else(): void
    {
        $other = Company::factory()->create();
        $foreign = LearningPath::factory()->for($other, 'owner')->create(['title' => 'Secret path']);
        $global = $this->path('Alpha', 'Bravo');
        $stranger = $this->member($other);
        (new PathMember)->forceFill(['company_id' => $other->id, 'learning_path_id' => $global->id, 'company_member_id' => $stranger->id, 'added_by' => $this->admin->id, 'added_at' => now()])->save();

        $this->actingAs($this->admin)->get(route('company.path', $foreign))->assertNotFound();
        $this->get(route('company.path', $global))->assertOk()->assertDontSee($stranger->user->name);
        $this->get(route('company.paths'))->assertOk()->assertDontSee('Secret path');
        $this->get(route('platform.path', $global))->assertNotFound();
        Livewire::test('pages::company.path', ['path' => $global])->call('leave', PathMember::query()->sole()->id)->assertNotFound();
        Livewire::test('path-editor', ['pathId' => $global->id])->assertNotFound();
        Livewire::test('path-editor', ['companyId' => $this->company->id, 'pathId' => $global->id])->assertNotFound();

        $this->actingAs($this->ann->user)->get(route('company.paths'))->assertForbidden();
        $this->actingAs($this->platformAdmin())->get(route('platform.path', $foreign))->assertNotFound();
        $this->get(route('platform.path', $global))->assertOk();
        $this->get(route('platform.paths'))->assertOk()->assertDontSee('Secret path');
    }
}
