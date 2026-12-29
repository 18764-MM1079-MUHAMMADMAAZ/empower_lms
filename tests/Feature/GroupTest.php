<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Departments\Actions\ManageGroups;
use App\Modules\Departments\Enums\DepartmentStatus;
use App\Modules\Departments\Models\Cohort;
use App\Modules\Departments\Models\Department;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class GroupTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    private User $manager;

    private CompanyMember $ann;

    private CompanyMember $ben;

    private ManageGroups $groups;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->manager = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $this->ben = $this->member($this->company, user: User::factory()->create(['name' => 'Ben Ray']));
        $this->groups = app(ManageGroups::class);
    }

    private function department(string $name, ?Department $parent = null): Department
    {
        return $this->groups->create($this->company, Department::class, $name, $parent?->id, $this->manager);
    }

    private function assertRefused(string $field, \Closure $change): void
    {
        try {
            $change();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());

            return;
        }

        $this->fail('The change was allowed.');
    }

    public function test_a_manager_keeps_departments_and_training_groups(): void
    {
        $clinic = $this->department('Clinical');

        Livewire::actingAs($this->manager)->test('member-groups', ['kind' => 'department', 'companyId' => $this->company->id])
            ->call('add')->call('save')->assertHasErrors('name')
            ->set(['name' => 'Nurses', 'parent' => (string) $clinic->id])->call('save')->assertHasNoErrors()
            ->set('find', 'ann')->assertSee('Ann Lee')
            ->set('people', [(string) $this->ann->id])->call('addPeople')->assertHasNoErrors()->assertSee('1 person');

        $nurses = Department::query()->where('name', 'Nurses')->sole();
        $this->assertSame([$clinic->id, [$this->ann->id]], [$nurses->parent_id, $nurses->members->modelKeys()]);

        Livewire::test('member-groups', ['kind' => 'cohort', 'companyId' => $this->company->id])
            ->call('add')->set('name', 'New hires')->call('save')->assertHasNoErrors()
            ->set('find', 'ann')->assertSee('Ann Lee')->assertDontSee('Ben Ray')->set('find', '')
            ->set('people', [(string) $this->ann->id, (string) $this->ben->id])->call('addPeople')
            ->call('removePerson', $this->ann->id)->set('name', 'New hires 2027')->call('save')
            ->assertSee('New hires 2027');

        $this->assertSame([$this->ben->id], Cohort::query()->sole()->members->modelKeys());
        $this->actingAs($this->manager)->get(route('company.person', $this->ben))->assertSee('New hires 2027');
        $this->assertDatabaseHas('audit_logs', ['action' => 'group.member_removed', 'actor_id' => $this->manager->id]);
    }

    public function test_a_department_cannot_be_part_of_itself(): void
    {
        $a = $this->department('A');
        $b = $this->department('B', $a);
        $c = $this->department('C', $b);

        $this->assertRefused('parent', fn () => $this->groups->update($a, 'A', $a->id, $this->manager));
        $this->assertRefused('parent', fn () => $this->groups->update($a, 'A', $c->id, $this->manager));

        $this->groups->update($c, 'C', $a->id, $this->manager);
        $this->groups->update($b, 'B', $c->id, $this->manager);
        $this->assertSame([null, $c->id, $a->id], [$a->fresh()->parent_id, $b->fresh()->parent_id, $c->fresh()->parent_id]);
    }

    public function test_names_are_unique_next_to_each_other_only(): void
    {
        $a = $this->department('A');
        $this->department('Front desk', $a);
        $this->department('Front desk');

        $this->assertRefused('name', fn () => $this->department('Front desk', $a));
        $this->assertRefused('name', fn () => $this->department(' a '));
    }

    public function test_archiving_keeps_the_people_and_needs_empty_branches(): void
    {
        $a = $this->department('A');
        $b = $this->department('B', $a);
        $this->groups->addMembers($b, [$this->ann->id], $this->manager);

        $this->assertRefused('group', fn () => $this->groups->archive($a, $this->manager));
        $this->groups->archive($b, $this->manager);
        $this->groups->archive($a, $this->manager);

        $this->assertSame([DepartmentStatus::Archived, 1], [$b->fresh()->status, $b->members()->count()]);
        $this->assertRefused('parent', fn () => $this->department('C', $a));
        $this->department('A');
    }

    public function test_a_department_manager_sees_only_their_people(): void
    {
        $lead = $this->member($this->company, user: User::factory()->create(['name' => 'Lia Lead']));
        $top = $this->department('Clinical');
        $below = $this->department('Nurses', $top);
        $this->groups->addMembers($below, [$this->ann->id], $this->manager);
        $course = Enrollment::factory()->for($this->ann, 'member')->create()->course;

        $this->actingAs($lead->user)->get(route('company.people'))->assertForbidden();
        $this->groups->appoint($top, $lead->id, $this->admin);

        $this->get(route('company.people'))->assertOk()->assertSee('Ann Lee')->assertDontSee('Ben Ray');
        $this->get(route('company.person', $this->ann))->assertOk()->assertSee($course->title)
            ->assertDontSee('Save training role')->assertDontSee('Withdraw')->assertDontSee('Suspend</')->assertDontSee('Enroll in courses');
        $this->get(route('company.person', $this->ben))->assertNotFound();
        $this->get(route('company.enrollments'))->assertForbidden();
        $this->get(route('company.groups'))->assertForbidden();
        Livewire::test('member-training', ['memberId' => $this->ann->id])->call('pause', $this->ann->fresh()->id)->assertStatus(404);
        $enrollment = Enrollment::query()->sole();
        Livewire::test('member-training', ['memberId' => $this->ann->id])->call('pause', $enrollment->id)->assertForbidden();

        $people = app(PeopleAccess::class);
        app(SuspendMembership::class)->handle($lead, SuspensionReason::RemovedByCompany);
        $this->assertFalse($people->seesAny($lead->user, $this->company->id));
        $this->assertSame(0, $people->visible($lead->user, $this->company->id)->count());
    }

    public function test_an_archived_department_gives_its_manager_nothing(): void
    {
        $top = $this->department('Clinical');
        $this->groups->addMembers($top, [$this->ann->id], $this->manager);
        $this->groups->appoint($top, $this->ben->id, $this->admin);
        $this->assertSame([$this->ann->id], app(PeopleAccess::class)->visible($this->ben->user, $this->company->id)->pluck('id')->all());

        $this->groups->archive($top, $this->manager);

        $this->assertFalse(app(PeopleAccess::class)->seesAny($this->ben->user, $this->company->id));
    }

    public function test_only_an_admin_appoints_managers_and_nobody_themselves(): void
    {
        $department = $this->department('Clinical');
        $officeManager = $this->member($this->company, AccessRole::OfficeManager)->user;
        $adminMember = $this->company->members()->where('user_id', $this->admin->id)->sole();

        foreach ([[$this->ann->id, $officeManager], [$adminMember->id, $this->admin]] as [$memberId, $by]) {
            try {
                $this->groups->appoint($department, $memberId, $by);
                $this->fail('The appointment was allowed.');
            } catch (AuthorizationException) {
                $this->assertSame(0, $department->managers()->count());
            }
        }

        Livewire::actingAs($this->admin)->test('member-groups', ['kind' => 'department', 'companyId' => $this->company->id])->call('open', $department->id)
            ->set('manager', (string) $this->ann->id)->call('appoint')->assertHasNoErrors();
        $this->assertSame([$this->ann->id], $department->managers->modelKeys());

        $this->expectException(AuthorizationException::class);
        $this->groups->dismiss($department, $this->ann->id, $officeManager);
    }

    public function test_a_learner_cannot_change_groups(): void
    {
        $department = $this->department('Clinical');

        foreach ([
            fn () => $this->groups->create($this->company, Cohort::class, 'X', null, $this->ann->user),
            fn () => $this->groups->update($department, 'X', null, $this->ann->user),
            fn () => $this->groups->archive($department, $this->ann->user),
            fn () => $this->groups->addMembers($department, [$this->ann->id], $this->ann->user),
            fn () => $this->groups->removeMember($department, $this->ann->id, $this->ann->user),
        ] as $change) {
            try {
                $change();
                $this->fail('The change was allowed.');
            } catch (AuthorizationException) {
                $this->assertSame('Clinical', $department->fresh()->name);
            }
        }
    }

    public function test_a_whole_group_is_enrolled_at_once(): void
    {
        $top = $this->department('Clinical');
        $below = $this->department('Nurses', $top);
        $this->groups->addMembers($below, [$this->ann->id, $this->ben->id], $this->manager);
        $cohort = $this->groups->create($this->company, Cohort::class, 'New hires', null, $this->manager);
        $empty = $this->groups->create($this->company, Cohort::class, 'Empty', null, $this->manager);
        $cara = $this->member($this->company);
        $this->groups->addMembers($cohort, [$this->ann->id, $cara->id], $this->manager);
        app(SuspendMembership::class)->handle($this->ben, SuspensionReason::RemovedByCompany);
        $course = Course::factory()->create();

        Livewire::actingAs($this->manager)->test('pages::company.enrollments')
            ->set('group', "cohort-{$empty->id}")->assertHasErrors('people')
            ->set('group', "department-{$top->id}")->assertHasNoErrors()->assertSet('people', [(string) $this->ann->id])
            ->set('group', "cohort-{$cohort->id}")->assertSet('people', [(string) $this->ann->id, (string) $cara->id])->assertSet('group', '')
            ->set('courses', [(string) $course->id])->call('enroll')->assertHasNoErrors()->assertSee('2 enrollments added.');
    }
}
