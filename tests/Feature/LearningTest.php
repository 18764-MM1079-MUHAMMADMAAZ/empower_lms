<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Services\CourseProgress;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $ann;

    private Course $course;

    private CourseSection $section;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $this->course = Course::factory()->create(['title' => 'Privacy']);
        $this->section = CourseSection::factory()->for($this->course)->create();
        $this->enrollment = Enrollment::factory()->for($this->ann, 'member')->for($this->course)->create();
        $this->actingAs($this->ann->user);
    }

    private function lesson(string $title, int $position, bool $isRequired = true): Lesson
    {
        return Lesson::factory()->for($this->section, 'section')->create(['title' => $title, 'position' => $position, 'is_required' => $isRequired]);
    }

    private function percent(): int
    {
        $enrollment = $this->enrollment->fresh('course');
        $list = app(CourseProgress::class)->for(collect([$enrollment]))[$enrollment->id];

        // A list and the course page must never disagree.
        $this->assertEquals($list, app(CourseProgress::class)->outline($enrollment)->progress());

        return $list->percent();
    }

    public function test_a_learner_works_through_a_course(): void
    {
        [$one, $two, $extra, $three] = [$this->lesson('One', 1), $this->lesson('Two', 2), $this->lesson('Extra', 3, false), $this->lesson('Three', 4)];
        $overview = route('training', $this->enrollment);
        $page = fn (Lesson $lesson): string => route('training.lesson', [$this->enrollment, $lesson]);

        $this->get($overview)->assertOk()->assertSee('Start')->assertSee($page($one));
        $this->get($page($one))->assertOk()->assertSee(strip_tags($one->body))->assertSee('Mark as done')->assertDontSee('Previous');
        $this->assertDatabaseHas('lesson_progress', ['lesson_id' => $one->id, 'completed_at' => null]);
        $this->get($overview)->assertSee('Continue');

        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $one])->call('done')->assertRedirect($page($two));
        $this->assertSame(33, $this->percent());
        $this->get(route('dashboard'))->assertSee('33%');
        $this->get($overview)->assertSee($page($two));

        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $two])->call('done')->assertRedirect($page($extra));
        $this->assertSame(66, $this->percent());
        $this->assertSame(EnrollmentStatus::Active, $this->enrollment->fresh()->status);

        // The optional lesson is not needed.
        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $three])->call('done')->assertRedirect($overview);
        $this->assertSame(EnrollmentStatus::Completed, $this->enrollment->fresh()->status);
        $this->assertNotNull($this->enrollment->fresh()->completed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.status_changed', 'actor_id' => $this->ann->user_id, 'company_id' => $this->company->id]);
        $this->get($overview)->assertSee('You finished this course');
        $this->get(route('dashboard'))->assertSee('Finished on');
    }

    public function test_a_finished_course_stays_finished(): void
    {
        $lesson = $this->lesson('One', 1);
        $page = Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $lesson])->call('done');
        $finishedAt = $this->enrollment->fresh()->completed_at;
        $new = $this->lesson('New', 2);

        $this->travel(2)->days();
        $this->assertSame(100, $this->percent());
        $page->call('done');
        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $new])->call('done');
        $this->assertEquals($finishedAt, $this->enrollment->fresh()->completed_at);
        $this->assertEquals($finishedAt, LessonProgress::query()->where('lesson_id', $lesson->id)->sole()->completed_at);
    }

    public function test_optional_lessons_count_when_there_is_nothing_else(): void
    {
        $this->assertSame(0, $this->percent());
        $first = $this->lesson('One', 1, false);
        $this->lesson('Two', 2, false);

        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $first])->call('done');
        $this->assertSame(50, $this->percent());
    }

    public function test_a_removed_lesson_no_longer_counts(): void
    {
        [$one, $two] = [$this->lesson('One', 1), $this->lesson('Two', 2)];
        $page = Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $one])->call('done');
        $one->delete();

        $this->assertSame(0, $this->percent());
        $this->get(route('training.lesson', [$this->enrollment, $one]))->assertNotFound();
        $page->call('done')->assertNotFound();
        $this->get(route('training.lesson', [$this->enrollment, $two]))->assertOk();
    }

    public function test_a_lesson_of_another_course_never_counts(): void
    {
        $this->lesson('One', 1);
        $other = Lesson::factory()->create();

        $this->get(route('training.lesson', [$this->enrollment, $other]))->assertNotFound();
        $this->expectException(QueryException::class);
        DB::table('lesson_progress')->insert(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $other->id, 'course_id' => $this->course->id, 'opened_at' => now()]);
    }

    public function test_nothing_is_recorded_once_the_course_is_closed(): void
    {
        $lesson = $this->lesson('One', 1);
        $page = Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $lesson]);
        $this->enrollment->forceFill(['status' => EnrollmentStatus::Suspended])->save();

        $page->call('done')->assertHasErrors('lesson')->assertSee('paused this course')->assertDontSee(strip_tags($lesson->body));
        $this->assertNull(LessonProgress::query()->sole()->completed_at);
        $this->assertSame(EnrollmentStatus::Suspended, $this->enrollment->fresh()->status);
    }

    public function test_a_second_cycle_starts_from_nothing(): void
    {
        $lesson = $this->lesson('One', 1);
        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $lesson])->call('done');
        $this->enrollment = Enrollment::factory()->for($this->ann, 'member')->for($this->course)->create(['cycle' => 2]);

        $this->assertSame(0, $this->percent());
    }

    public function test_a_manager_sees_progress_but_records_none(): void
    {
        [$one] = [$this->lesson('One', 1), $this->lesson('Two', 2)];
        Livewire::test('pages::training-lesson', ['enrollment' => $this->enrollment, 'lesson' => $one])->call('done');
        $manager = $this->member($this->company, AccessRole::CompanyManager)->user;

        $this->actingAs($manager)->get(route('company.enrollments'))->assertOk()->assertSee('50%');
        $this->get(route('company.person', $this->ann))->assertOk()->assertSee('50%');
        $this->get(route('training.lesson', [$this->enrollment, $one]))->assertNotFound();
    }
}
