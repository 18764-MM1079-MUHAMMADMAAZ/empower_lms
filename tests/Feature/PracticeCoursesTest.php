<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Certificates\Actions\ManageCertificateDesign;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeAvailability;
use App\Modules\Courses\Actions\DeleteCourse;
use App\Modules\Courses\Models\CompanyCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Courses\Services\PracticeCourses;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

/** What a Super Admin assigns to a practice, and what they can delete. */
class PracticeCoursesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        $this->admin = $this->platformAdmin();
    }

    /** @return list<string> */
    private function available(): array
    {
        return Course::query()->availableTo($this->company)->orderBy('title')->pluck('title')->all();
    }

    public function test_a_super_admin_assigns_and_takes_away_courses_of_a_practice(): void
    {
        $everyone = Course::factory()->create(['title' => 'Everyone']);
        $selected = Course::factory()->create(['title' => 'Selected', 'is_available_by_default' => false]);
        Course::factory()->for($this->company, 'owner')->create(['title' => 'Fire plan']);
        Course::factory()->for(Company::factory(), 'owner')->create(['title' => 'Of others']);
        $this->actingAs($this->admin)->get(route('platform.company', $this->company))->assertOk()->assertSee(['Riverside', 'Fire plan', '1 of 2 assigned'])->assertDontSee('Of others');

        $page = Livewire::test('pages::platform.company', ['company' => $this->company])->call('assign', $selected->id, true)->assertSee('2 of 2 assigned');
        $this->assertSame(['Everyone', 'Fire plan', 'Selected'], $this->available());

        $page->call('assign', $everyone->id, false)->set('show', 'assigned')->assertSee('Selected')->assertDontSee('Everyone');
        $this->assertSame(['Fire plan', 'Selected'], $this->available());

        // Back to what the courses say by themselves: nothing is left behind.
        $page->call('assign', $everyone->id, true)->call('assign', $selected->id, false);
        $this->assertDatabaseEmpty('company_courses');
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.availability_changed', 'company_id' => $this->company->id, 'actor_id' => $this->admin->id]);
    }

    public function test_a_course_can_be_assigned_for_certain_days(): void
    {
        $this->travelTo('2027-03-01 12:00');
        $course = Course::factory()->create(['title' => 'Spring']);
        $page = Livewire::actingAs($this->admin)->test('pages::platform.company', ['company' => $this->company])
            ->call('editDays', $course->id)->set(['from' => '2027-03-10', 'until' => '2027-03-01'])->call('saveDays')->assertHasErrors('until')
            ->set('until', '2027-03-20')->call('saveDays')->assertHasNoErrors()->assertSee(['Starts later', 'Mar 10, 2027 to Mar 20, 2027']);
        $this->assertSame([], $this->available());

        $this->travelTo('2027-03-20 23:00');
        $page->call('$refresh')->assertDontSee(['Starts later', 'Ended']);
        $this->assertSame(['Spring'], $this->available());

        $this->travelTo('2027-03-21 01:00');
        $page->call('$refresh')->assertSee('Ended')->call('editDays', $course->id)->assertSet('until', '2027-03-20')->set(['from' => '', 'until' => ''])->call('saveDays');
        $this->assertDatabaseEmpty('company_courses');
        $this->assertSame(['Spring'], $this->available());
    }

    public function test_the_list_counts_what_each_practice_can_use(): void
    {
        [$a, $b] = Course::factory()->count(2)->create()->all();
        $selected = Course::factory()->create(['is_available_by_default' => false]);
        Course::factory()->for($this->company, 'owner')->create();
        $other = Company::factory()->create();
        $change = app(ChangeAvailability::class);
        $change->assign($a, $this->company, false, $this->admin);
        $change->setFor($b, $this->company, true, null, today()->subDay()->toDateString(), $this->admin);
        $change->assign($selected, $this->company, true, $this->admin);

        $counts = app(PracticeCourses::class)->counts(collect([$this->company->id, $other->id]));

        foreach ([$this->company, $other] as $company) {
            $this->assertSame(Course::query()->availableTo($company)->count(), $counts[$company->id]);
        }

        $this->assertSame([2, 2], array_values($counts));
    }

    public function test_only_super_admins_assign_and_delete(): void
    {
        $practiceAdmin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $course = Course::factory()->create();
        $page = Livewire::actingAs($this->admin)->test('pages::platform.company', ['company' => $this->company]);

        $this->actingAs($practiceAdmin)->get(route('platform.company', $this->company))->assertNotFound();
        $page->call('assign', $course->id, false)->assertNotFound();
        Livewire::test('pages::platform.courses')->assertNotFound();
        $this->assertDatabaseEmpty('company_courses');

        $this->expectException(AuthorizationException::class);
        app(DeleteCourse::class)->handle($course, $practiceAdmin);
    }

    public function test_a_practices_own_or_archived_course_cannot_be_assigned(): void
    {
        $own = Course::factory()->for(Company::factory(), 'owner')->create();

        Livewire::actingAs($this->admin)->test('pages::platform.company', ['company' => $this->company])->call('assign', $own->id, true)->assertNotFound();
        $this->expectException(InvalidArgumentException::class);
        app(DeleteCourse::class)->handle($own, $this->admin);
    }

    public function test_an_unused_course_is_deleted_with_everything_in_it(): void
    {
        Storage::fake('lessons');
        $course = Course::factory()->create(['title' => 'Mistake']);
        $kept = Quiz::factory()->question('Stays?', ['Yes', 'No'], ['Yes'])->create();
        $section = CourseSection::factory()->for($course)->create();
        $lesson = Lesson::factory()->for($section, 'section')->create();
        $removed = Lesson::factory()->for($section, 'section')->create();
        $removed->delete();
        Quiz::factory()->for($lesson)->question('Why?', ['A', 'B'], ['A'])->create();
        Storage::disk('lessons')->put('2027/01/x.pdf', 'x');
        (new LessonFile)->forceFill(['lesson_id' => $removed->id, 'path' => '2027/01/x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size' => 1, 'checksum' => str_repeat('a', 64)])->save();
        CourseAssignmentRule::factory()->for($course)->create();
        (new CompanyCourse)->forceFill(['company_id' => $this->company->id, 'course_id' => $course->id, 'is_available' => false])->save();
        $course->prerequisites()->attach($kept->lesson->course_id);

        foreach (['course' => $course->id, 'lesson' => $lesson->id] as $kind => $id) {
            DB::table('moodle_records')->insert(['kind' => $kind, 'moodle_id' => 7, 'record_id' => $id]);
        }

        Livewire::actingAs($this->admin)->test('pages::platform.course', ['course' => $course])->assertSee('Nobody was ever enrolled')->call('delete')->assertRedirect(route('platform.courses'));

        $this->assertSame([$kept->lesson->course_id], Course::query()->pluck('id')->all());
        $this->assertSame([1, 1, 1], [Lesson::withTrashed()->count(), Quiz::query()->count(), DB::table('quiz_questions')->count()]);

        foreach (['lesson_files', 'course_assignment_rules', 'company_courses', 'course_prerequisites', 'moodle_records'] as $table) {
            $this->assertDatabaseEmpty($table);
        }

        Storage::disk('lessons')->assertMissing('2027/01/x.pdf');
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.deleted', 'subject_id' => $course->id, 'actor_id' => $this->admin->id]);
    }

    public function test_a_course_with_training_records_or_followers_stays(): void
    {
        $used = Course::factory()->create(['title' => 'Used']);
        Enrollment::factory()->for($used)->completed()->create();
        $first = Course::factory()->create(['title' => 'First']);
        Course::factory()->create(['title' => 'Second'])->prerequisites()->attach($first);

        Livewire::actingAs($this->admin)->test('pages::platform.courses')->assertSeeHtml("delete({$first->id})")->assertDontSeeHtml("delete({$used->id})")
            ->call('delete', $used->id)->assertHasErrors('delete')->assertSee('can only be archived')
            ->call('delete', $first->id)->assertHasErrors('delete')->assertSee('Remove it there first');
        $this->assertDatabaseCount('courses', 3);
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_only_an_unused_certificate_design_is_deleted(): void
    {
        $manage = app(ManageCertificateDesign::class);
        [$unused, $used, $standard] = array_map(fn (string $name): CertificateDesign => $manage->create($name, $this->admin), ['Unused', 'Used', 'Standard']);
        Course::factory()->create(['certificate_design_id' => $used->id]);
        $manage->changeSettings(true, $standard->id, $this->admin);

        Livewire::actingAs($this->admin)->test('pages::platform.certificates')->call('delete', $used->id)->assertHasErrors('delete')
            ->call('delete', $standard->id)->assertHasErrors('delete')->call('delete', $unused->id)->assertHasNoErrors()->assertSee('The design is deleted.');
        $this->assertSame(['Standard', 'Used'], CertificateDesign::query()->orderBy('name')->pluck('name')->all());
        $this->assertDatabaseCount('certificate_design_versions', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'certificate_design.deleted', 'subject_id' => $unused->id]);
    }

    public function test_a_design_of_an_issued_certificate_stays(): void
    {
        $manage = app(ManageCertificateDesign::class);
        $design = $manage->create('Issued', $this->admin);
        $enrollment = Enrollment::factory()->completed()->create();
        DB::table('certificates')->insert([
            'enrollment_id' => $enrollment->id, 'company_id' => $enrollment->company_id, 'user_id' => $enrollment->member->user_id, 'number' => 'EMP-1', 'design' => 'custom',
            'certificate_design_version_id' => $design->versions()->value('id'), 'learner_name' => 'A', 'course_title' => 'B', 'company_name' => 'C', 'completed_at' => now(), 'issued_at' => now(),
        ]);

        $this->expectException(ValidationException::class);
        $manage->delete($design, $this->admin);
    }
}
