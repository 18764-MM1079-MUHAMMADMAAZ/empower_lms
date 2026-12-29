<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeAvailability;
use App\Modules\Courses\Actions\ChangePrerequisites;
use App\Modules\Courses\Actions\ManageCourse;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\CompanyCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Roles\Enums\AccessRole;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class CourseTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $companyAdmin;

    private User $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        $this->companyAdmin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->platformAdmin = $this->platformAdmin();
    }

    /** @return list<string> */
    private function available(?Company $company = null): array
    {
        return Course::query()->availableTo($company ?? $this->company)->orderBy('title')->pluck('title')->all();
    }

    private function addLesson(Course $course): void
    {
        Lesson::factory()->for(CourseSection::factory()->for($course), 'section')->create();
    }

    private function assertRefused(Closure $change): void
    {
        try {
            $change();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The change was allowed.');
    }

    public function test_a_company_admin_creates_and_publishes_a_course_for_the_own_practice(): void
    {
        $category = CourseCategory::factory()->create(['name' => 'Safety']);
        Livewire::actingAs($this->companyAdmin)->test('pages::company.courses')->set('title', ' Front desk ')->call('create');
        $course = Course::query()->sole();
        $this->assertSame([$this->company->id, 'Front desk', CourseStatus::Draft], [$course->owner_company_id, $course->title, $course->status]);
        $this->assertSame([], $this->available());

        $this->get(route('company.course', $course))->assertOk()->assertSee('Front desk');
        Livewire::test('course-editor', ['companyId' => $this->company->id, 'courseId' => $course->id])
            ->set(['title' => 'Front desk basics', 'description' => 'How we greet people', 'category' => (string) $category->id])->call('save')->assertHasNoErrors()->assertSee('Saved.')
            ->call('publish')->assertHasErrors('status');
        $this->addLesson($course);
        Livewire::test('course-editor', ['companyId' => $this->company->id, 'courseId' => $course->id])->call('publish')->assertHasNoErrors();

        $this->assertSame(['Front desk basics'], $this->available());
        $this->assertSame([], $this->available(Company::factory()->create()));
        $this->get(route('company.courses'))->assertSee('Front desk basics')->assertSee('Safety')->assertSee('Published');
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.status_changed', 'company_id' => $this->company->id, 'actor_id' => $this->companyAdmin->id]);
    }

    public function test_a_platform_admin_creates_a_global_course(): void
    {
        Livewire::actingAs($this->platformAdmin)->test('pages::platform.courses')->set('title', 'HIPAA Privacy')->call('create');
        $course = Course::query()->sole();
        $this->assertTrue($course->isGlobal());

        $this->get(route('platform.course', $course))->assertOk()->assertSee('Every practice');
        $this->addLesson($course);
        Livewire::test('course-editor', ['courseId' => $course->id])->call('publish');

        $this->assertSame(['HIPAA Privacy'], $this->available());
    }

    public function test_only_the_right_admin_changes_a_course(): void
    {
        $global = Course::factory()->create();
        $own = Course::factory()->for($this->company, 'owner')->create();
        $manager = $this->member($this->company, AccessRole::Learner)->user;
        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;
        $manage = app(ManageCourse::class);
        $prerequisites = app(ChangePrerequisites::class);

        foreach ([[$global, $this->companyAdmin], [$own, $manager], [$own, $stranger]] as [$course, $by]) {
            $this->assertRefused(fn () => $manage->create($course->owner, 'New', $by));
            $this->assertRefused(fn () => $manage->update($course, 'New', null, null, $by));
            $this->assertRefused(fn () => $manage->changeStatus($course, CourseStatus::Archived, $by));
            $this->assertRefused(fn () => $prerequisites->add($course, Course::factory()->create(), $by));
            $this->assertRefused(fn () => $prerequisites->remove($course, 1, $by));
        }

        $this->assertRefused(fn () => app(ChangeAvailability::class)->setDefault($global, false, $this->companyAdmin));
        $this->assertSame([$global->title, $own->title], [$global->fresh()->title, $own->fresh()->title]);
    }

    public function test_only_published_courses_are_available_and_none_goes_back_to_draft(): void
    {
        $course = Course::factory()->create(['title' => 'A', 'status' => CourseStatus::Draft]);
        $this->addLesson($course);
        $manage = app(ManageCourse::class);
        $this->assertSame([], $this->available());

        $manage->changeStatus($course, CourseStatus::Published, $this->platformAdmin);
        $this->assertSame(['A'], $this->available());
        $manage->changeStatus($course, CourseStatus::Archived, $this->platformAdmin);
        $this->assertSame([], $this->available());
        $manage->changeStatus($course, CourseStatus::Published, $this->platformAdmin);

        $this->expectException(ValidationException::class);
        $manage->changeStatus($course, CourseStatus::Draft, $this->platformAdmin);
    }

    public function test_a_practice_setting_goes_before_the_default(): void
    {
        $everyone = Course::factory()->create(['title' => 'For all']);
        $selected = Course::factory()->create(['title' => 'Selected', 'is_available_by_default' => false]);
        $other = Company::factory()->create();
        $this->assertSame(['For all'], $this->available());

        $change = app(ChangeAvailability::class);
        $change->setFor($everyone, $this->company, false, null, null, $this->platformAdmin);
        $change->setFor($selected, $this->company, true, null, null, $this->platformAdmin);

        $this->assertSame(['Selected'], $this->available());
        $this->assertSame(['For all'], $this->available($other));

        $change->clearFor($everyone, $this->company, $this->platformAdmin);
        $change->setDefault($selected, true, $this->platformAdmin);
        $this->assertSame(['For all', 'Selected'], $this->available());
        $this->assertSame(['For all', 'Selected'], $this->available($other));
    }

    public function test_the_first_and_last_day_count(): void
    {
        $course = Course::factory()->create(['title' => 'A']);
        app(ChangeAvailability::class)->setFor($course, $this->company, true, '2027-03-10', '2027-03-20', $this->platformAdmin);

        foreach (['2027-03-09 23:59' => [], '2027-03-10 00:00' => ['A'], '2027-03-20 23:59' => ['A'], '2027-03-21 00:00' => []] as $moment => $expected) {
            $this->travelTo(Carbon::parse($moment, 'America/New_York')->utc());
            $this->assertSame($expected, $this->available(), $moment);
        }
    }

    public function test_a_platform_admin_sets_a_practice_on_the_page(): void
    {
        $course = Course::factory()->create();
        $page = Livewire::actingAs($this->platformAdmin)->test('pages::platform.course', ['course' => $course])
            ->set('practice', 'River')->assertSee('Riverside')
            ->set(['company' => (string) $this->company->id, 'from' => '2027-02-01', 'until' => '2027-01-01'])->call('saveException')->assertHasErrors('until')
            ->set('until', '2027-02-01')->call('saveException')->assertHasNoErrors();
        $this->assertSame(['2027-02-01', '2027-02-01'], [CompanyCourse::query()->sole()->available_from->toDateString(), CompanyCourse::query()->sole()->available_until->toDateString()]);

        $page->set(['company' => (string) $this->company->id, 'available' => '0'])->call('saveException')->assertHasNoErrors();
        $this->assertFalse(CompanyCourse::query()->sole()->is_available);

        $page->call('removeException', $this->company->id)->call('setDefault', false);
        $this->assertDatabaseEmpty('company_courses');
        $this->assertFalse($course->fresh()->is_available_by_default);
        $this->assertDatabaseCount('audit_logs', 6);
    }

    public function test_the_checklist_says_what_a_course_still_needs(): void
    {
        $course = Course::factory()->create(['title' => 'Draft', 'description' => null, 'status' => CourseStatus::Draft]);
        $editor = Livewire::actingAs($this->platformAdmin)->test('course-editor', ['courseId' => $course->id])
            ->assertSee(['Not written yet', 'Needs at least one', 'Every practice', 'Add a lesson first, then you can publish.']);

        $this->addLesson($course);
        $course->forceFill(['is_available_by_default' => false])->save();
        $editor->dispatch('course-changed')->assertSee(['1 lesson', 'No practice yet'])->assertDontSee('Needs at least one')
            // Publishing also saves what was typed.
            ->set(['title' => 'Ready', 'description' => 'What you learn'])->call('publish')->assertHasNoErrors()->assertDispatched('course-saved')->assertSee('The course is published.');
        $this->assertSame(['Ready', 'What you learn', CourseStatus::Published], [$course->refresh()->title, $course->description, $course->status]);

        $editor->set('title', '')->call('publish')->assertHasErrors('title');
    }

    public function test_a_practice_from_an_earlier_search_is_not_saved(): void
    {
        $course = Course::factory()->create();

        Livewire::actingAs($this->platformAdmin)->test('pages::platform.course', ['course' => $course])
            ->set('practice', 'River')->set('company', (string) $this->company->id)
            ->set('practice', 'nobody')->assertSee('No practice has this name or ID.')->call('saveException')->assertHasErrors('company');
        $this->assertDatabaseEmpty('company_courses');
    }

    public function test_a_practices_own_course_cannot_be_offered_to_others(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ChangeAvailability::class)->setFor(Course::factory()->for($this->company, 'owner')->create(), Company::factory()->create(), true, null, null, $this->platformAdmin);
    }

    public function test_prerequisites_never_form_a_loop(): void
    {
        [$a, $b, $c] = Course::factory()->count(3)->create();
        $change = app(ChangePrerequisites::class);
        $change->add($a, $b, $this->platformAdmin);
        $change->add($b, $c, $this->platformAdmin);
        $change->add($a, $c, $this->platformAdmin);

        foreach ([[$a, $a], [$b, $a], [$c, $a]] as [$course, $required]) {
            try {
                $change->add($course, $required, $this->platformAdmin);
                $this->fail('A loop was accepted.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('course_prerequisites', 3);
            }
        }

        $change->remove($a, $b->id, $this->platformAdmin);
        $change->add($b, $a, $this->platformAdmin);
        $this->assertDatabaseCount('course_prerequisites', 3);
    }

    public function test_a_course_requires_only_courses_its_people_can_reach(): void
    {
        $own = Course::factory()->for($this->company, 'owner')->create(['title' => 'Own']);
        $global = Course::factory()->create(['title' => 'Global']);
        $foreign = Course::factory()->for(Company::factory(), 'owner')->create(['title' => 'Foreign']);
        $change = app(ChangePrerequisites::class);

        $this->assertRefused(fn () => $change->add($own, $foreign, $this->companyAdmin));
        $this->assertRefused(fn () => $change->add($global, $own, $this->platformAdmin));

        Livewire::actingAs($this->companyAdmin)->test('course-editor', ['companyId' => $this->company->id, 'courseId' => $own->id])
            ->assertSee('Global')->assertDontSee('Foreign')
            ->set('required', (string) $foreign->id)->call('addRequired')->assertHasErrors('required')
            ->set('required', (string) $global->id)->call('addRequired')->assertHasNoErrors();
        $this->assertSame(['Global'], $own->prerequisites()->availableTo($this->company)->pluck('title')->all());

        app(ManageCourse::class)->changeStatus($global, CourseStatus::Archived, $this->platformAdmin);
        $this->assertSame([], $own->prerequisites()->availableTo($this->company)->pluck('title')->all());
    }

    public function test_platform_admins_keep_the_categories(): void
    {
        $page = Livewire::actingAs($this->platformAdmin)->test('pages::platform.categories')
            ->set('name', 'Safety')->call('save')->assertHasNoErrors()
            ->set('name', 'safety')->call('save')->assertHasErrors('name');
        $category = CourseCategory::query()->sole();
        $page->call('edit', $category->id)->set('name', 'Workplace safety')->call('save')->assertHasNoErrors();
        $this->assertSame('Workplace safety', $category->fresh()->name);

        $course = Course::factory()->for($category, 'category')->create();
        $page->call('delete', $category->id)->assertHasErrors('category');
        $course->forceFill(['category_id' => null])->save();
        $page->call('delete', $category->id);
        $this->assertDatabaseEmpty('course_categories');
    }
}
