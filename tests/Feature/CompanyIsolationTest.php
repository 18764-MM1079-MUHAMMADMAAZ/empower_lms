<?php

namespace Tests\Feature;

use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Companies\Models\JoinRequest;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Departments\Models\Cohort;
use App\Modules\Departments\Models\Department;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class CompanyIsolationTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $riverside;

    private Company $lakeside;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->riverside = Company::factory()->create(['name' => 'Riverside']);
        $this->lakeside = Company::factory()->create(['name' => 'Lakeside']);
    }

    public function test_every_company_route_is_covered_here(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route): bool => in_array('company', $route->gatherMiddleware(), true))
            ->map->getName()->sort()->values()->all();

        // Before adding a route to this list, add a test that opens it with a record of another company.
        $this->assertSame(['access', 'company.approvals', 'company.bulk-upload', 'company.course', 'company.course.preview', 'company.courses', 'company.enrollments', 'company.groups', 'company.invitations', 'company.logo', 'company.overview', 'company.path', 'company.paths', 'company.people', 'company.person', 'company.policies', 'company.policy', 'company.reports', 'company.rules', 'company.session', 'company.sessions', 'dashboard', 'policies', 'policy', 'training', 'training.lesson'], $routes);
    }

    public function test_company_pages_need_a_sign_in(): void
    {
        $member = $this->member($this->riverside);

        foreach ([route('dashboard'), route('company.overview'), route('company.reports'), route('platform.reports'), route('company.people'), route('company.invitations'), route('company.approvals'), route('company.courses'), route('company.enrollments'), route('company.bulk-upload'), route('company.groups'), route('company.rules'), route('access'), route('company.person', $member), route('companies.choose'), route('platform.companies')] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_an_admin_sees_only_their_own_company(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $colleague = $this->member($this->riverside);
        $stranger = $this->member($this->lakeside);

        $this->actingAs($admin->user)->get(route('company.people'))
            ->assertOk()->assertSee($colleague->user->email)->assertDontSee($stranger->user->email);
        $this->get(route('company.person', $colleague))->assertOk()->assertSee($colleague->user->email);
        $this->get(route('company.person', $stranger))->assertNotFound();
        Livewire::test('pages::company.people')->set('search', $stranger->user->email)->assertSee('Nobody found');
        // Every report has its own test in ReportTest.
        $this->get(route('company.overview'))->assertOk()->assertDontSee('Lakeside');
        $this->get(route('company.reports'))->assertOk()->assertSee($colleague->user->email)->assertDontSee($stranger->user->email);
    }

    public function test_an_admin_of_one_company_is_only_a_learner_in_another(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $learner = $this->member($this->lakeside, user: $admin->user);

        $this->actingAs($admin->user);
        $this->post(route('companies.switch'), ['company' => $this->riverside->id])->assertRedirect(route('dashboard'));
        $this->get(route('company.people'))->assertOk();
        $this->get(route('company.person', $learner))->assertNotFound();

        $this->post(route('companies.switch'), ['company' => $this->lakeside->id]);
        $this->get(route('company.people'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertSee('Lakeside')->assertDontSee(route('company.people'));
        $this->get(route('company.person', $learner))->assertNotFound();
        $this->get(route('company.person', $admin))->assertNotFound();
    }

    public function test_a_manager_of_two_companies_opens_records_of_the_current_one_only(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $other = $this->member($this->lakeside);

        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('company.person', $other))->assertNotFound();

        foreach (['suspend', 'reactivate', 'makeAdmin', 'removeAdmin', 'saveTrainingRole'] as $action) {
            $this->withSession(['company_id' => $this->lakeside->id]);
            $open = Livewire::test('pages::company.person', ['member' => $other])->assertOk();
            $this->withSession(['company_id' => $this->riverside->id]);
            $open->call($action)->assertNotFound();
        }

        $this->assertTrue($other->fresh()->isActive());
    }

    public function test_a_learner_cannot_open_people(): void
    {
        $learner = $this->member($this->riverside);
        $colleague = $this->member($this->riverside);

        $this->actingAs($learner->user);

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('company.people'))->assertForbidden();
        $this->get(route('company.person', $colleague))->assertNotFound();
    }

    public function test_a_company_id_from_the_browser_proves_nothing(): void
    {
        $learner = $this->member($this->riverside);
        $this->actingAs($learner->user);

        $this->post(route('companies.switch'), ['company' => $this->lakeside->id])->assertNotFound();
        $this->post(route('companies.switch'), ['company' => 'x'])->assertNotFound();
        $this->withSession(['company_id' => $this->lakeside->id])->get(route('dashboard'))->assertRedirect(route('companies.choose'));
    }

    public function test_someone_in_several_companies_chooses_first(): void
    {
        $member = $this->member($this->riverside);
        $this->member($this->lakeside, user: $member->user);

        $this->actingAs($member->user)->get(route('dashboard'))->assertRedirect(route('companies.choose'));
        $this->get(route('companies.choose'))->assertOk()->assertSeeInOrder(['Lakeside', 'Riverside']);
    }

    public function test_losing_the_open_company_never_moves_an_action_to_another(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);
        $page = Livewire::test('pages::company.people');

        app(SuspendMembership::class)->handle($admin, SuspensionReason::RemovedByCompany);

        $page->set('search', 'a')->assertStatus(419);
        $this->get(route('company.people'))->assertRedirect(route('companies.choose'));
    }

    public function test_a_refused_livewire_action_does_not_open_the_other_company(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);
        app(SuspendMembership::class)->handle($admin, SuspensionReason::RemovedByCompany);

        $this->get(route('company.people'), ['X-Livewire' => '1'])->assertForbidden();

        $this->flushHeaders()->get(route('company.people'))->assertRedirect(route('companies.choose'));
    }

    public function test_a_page_from_before_a_switch_is_out_of_date(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);
        $page = Livewire::test('pages::company.people');

        session(['company_id' => $this->lakeside->id]);

        $page->set('search', 'a')->assertStatus(419);
    }

    public function test_a_suspended_company_is_closed(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->riverside->forceFill(['status' => CompanyStatus::Suspended])->save();

        $this->actingAs($admin->user)->get(route('company.people'))->assertRedirect(route('companies.choose'));
        $this->get(route('companies.choose'))->assertOk()->assertSee('No active practice');
    }

    public function test_someone_blocked_while_signed_in_is_signed_out(): void
    {
        $member = $this->member($this->riverside);
        $this->actingAs($member->user)->get(route('dashboard'))->assertOk();

        $member->user->forceFill(['status' => UserStatus::Blocked])->save();

        $this->get(route('dashboard'))->assertForbidden()->assertSee('turned off');
        $this->assertGuest();
    }

    public function test_a_manager_cannot_touch_invitations_and_requests_of_another_company(): void
    {
        $manager = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $manager->user);
        $invitation = Invitation::factory()->for($this->lakeside)->create();
        $request = JoinRequest::factory()->for($this->lakeside)->create();
        $this->actingAs($manager->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('company.invitations'))->assertOk()->assertDontSee($invitation->email)->assertDontSee($request->email);

        foreach (['resend' => $invitation, 'cancel' => $invitation, 'approve' => $request, 'decline' => $request] as $action => $record) {
            Livewire::test('pages::company.invitations')->call($action, $record->id)->assertNotFound();
            $this->assertSame('open', $record->fresh()->status->value);
        }
    }

    public function test_an_admin_cannot_touch_role_requests_of_another_company(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $request = RoleRequest::factory()->for($this->member($this->lakeside), 'member')->create();
        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('company.approvals'))->assertOk()->assertDontSee($request->member->user->name);
        Livewire::test('role-requests', ['companyId' => $this->riverside->id])->call('review', $request->id)->assertNotFound();
        Livewire::test('role-requests', ['companyId' => $this->lakeside->id])->assertStatus(419);
        Livewire::test('role-requests')->assertNotFound();
        Livewire::test('pages::access')->call('withdraw', $request->id)->assertNotFound();
        $this->assertSame('pending', $request->fresh()->status->value);
    }

    public function test_an_admin_cannot_touch_courses_of_another_company(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $foreign = Course::factory()->for($this->lakeside, 'owner')->create(['title' => 'Lakeside secrets']);
        $global = Course::factory()->create();
        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('company.courses'))->assertOk()->assertDontSee('Lakeside secrets')->assertSee($global->title);
        $this->get(route('platform.courses'))->assertNotFound();
        $this->get(route('platform.course', $global))->assertNotFound();
        $this->get(route('platform.categories'))->assertNotFound();

        foreach ([$foreign, $global] as $course) {
            $this->get(route('company.course', $course))->assertNotFound();
            Livewire::test('course-editor', ['companyId' => $this->riverside->id, 'courseId' => $course->id])->assertNotFound();
            Livewire::test('course-editor', ['courseId' => $course->id])->assertNotFound();
            Livewire::test('course-content', ['companyId' => $this->riverside->id, 'courseId' => $course->id])->assertNotFound();
            Livewire::test('course-content', ['courseId' => $course->id])->assertNotFound();
        }

        $this->get(route('company.course.preview', $foreign))->assertNotFound();
        $this->get(route('platform.course.preview', $global))->assertNotFound();
        Livewire::test('course-editor', ['companyId' => $this->lakeside->id, 'courseId' => $foreign->id])->assertStatus(419);
        Livewire::test('course-content', ['companyId' => $this->lakeside->id, 'courseId' => $foreign->id])->assertStatus(419);
    }

    public function test_only_admins_open_courses(): void
    {
        $course = Course::factory()->for($this->riverside, 'owner')->create();

        foreach ([null, AccessRole::Learner] as $role) {
            $this->actingAs($this->member($this->riverside, $role)->user);

            $this->get(route('company.courses'))->assertForbidden();
            $this->get(route('company.rules'))->assertForbidden();
            Livewire::test('assignment-rules', ['companyId' => $this->riverside->id])->assertNotFound();
            $this->get(route('company.course', $course))->assertForbidden();
            $this->get(route('company.course.preview', $course))->assertForbidden();
            Livewire::test('course-content', ['companyId' => $this->riverside->id, 'courseId' => $course->id])->assertNotFound();
            Livewire::test('course-editor', ['companyId' => $this->riverside->id, 'courseId' => $course->id])->assertNotFound();
        }
    }

    public function test_a_manager_cannot_touch_enrollments_of_another_company(): void
    {
        $manager = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $manager->user);
        $foreign = Enrollment::factory()->for($this->member($this->lakeside), 'member')->create();
        $own = Enrollment::factory()->for($manager, 'member')->create();
        $this->actingAs($manager->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('company.enrollments'))->assertOk()->assertSee($own->course->title)->assertDontSee($foreign->member->user->name);
        Livewire::test('member-training', ['memberId' => $foreign->company_member_id])->assertNotFound();

        foreach (['pause', 'resume', 'withdraw'] as $action) {
            Livewire::test('member-training', ['memberId' => $manager->id])->call($action, $foreign->id)->assertNotFound();
        }

        $this->assertSame('active', $foreign->fresh()->status->value);
        $page = Livewire::test('pages::company.enrollments');
        session(['company_id' => $this->lakeside->id]);
        $page->set('search', 'a')->assertStatus(419);
    }

    public function test_groups_of_another_company_are_out_of_reach(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $own = Department::factory()->for($this->riverside)->create();
        $foreign = ['department' => Department::factory()->for($this->lakeside)->create(['name' => 'Foreign']), 'cohort' => Cohort::factory()->for($this->lakeside)->create(['name' => 'Foreign'])];
        $stranger = $this->member($this->lakeside);
        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('company.groups'))->assertOk()->assertDontSee('Foreign');

        foreach ($foreign as $kind => $group) {
            Livewire::test('member-groups', ['kind' => $kind, 'companyId' => $this->riverside->id])->call('open', $group->id)->assertNotFound();
            $page = Livewire::test('pages::company.enrollments')->set('group', "{$kind}-{$group->id}");
            $kind === 'cohort' ? $page->assertNotFound() : $page->assertSet('people', []);
        }

        Livewire::test('member-groups', ['kind' => 'department', 'companyId' => $this->riverside->id])->call('open', $own->id)
            ->set('people', [(string) $stranger->id])->call('addPeople')->assertHasErrors('people')
            ->set('parent', (string) $foreign['department']->id)->call('save')->assertHasErrors('parent')
            ->set('manager', (string) $stranger->id)->call('appoint')->assertNotFound();
        Livewire::test('member-groups', ['kind' => 'department', 'companyId' => $this->lakeside->id])->assertStatus(419);
        $this->assertDatabaseCount('department_members', 0);
    }

    public function test_an_upload_stays_in_the_open_company(): void
    {
        $manager = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $manager->user);
        $foreign = $this->member($this->lakeside);
        $file = fn (): UploadedFile => UploadedFile::fake()->createWithContent('staff.csv', "Name,Email,Role\nX,{$foreign->user->email},NP\n");
        $this->actingAs($manager->user)->withSession(['company_id' => $this->riverside->id]);

        // Someone of another practice is a stranger here: the report must not say that they have an account.
        $this->get(route('company.bulk-upload'))->assertOk();
        $page = Livewire::test('pages::company.bulk-upload')->set('file', $file())->call('check')->assertSee('Will be invited')->assertDontSee('Already');

        session(['company_id' => $this->lakeside->id]);
        $page->call('save')->assertStatus(419);
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_an_admin_cannot_touch_rules_of_another_company(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->member($this->lakeside, AccessRole::CompanyAdmin, $admin->user);
        $foreign = CourseAssignmentRule::factory()->for($this->lakeside)->for(Course::factory()->for($this->lakeside, 'owner'))->create();
        $global = CourseAssignmentRule::factory()->create();
        $this->actingAs($admin->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('company.rules'))->assertOk()->assertDontSee($foreign->course->title)->assertSee($global->course->title);
        $this->get(route('platform.rules'))->assertNotFound();
        Livewire::test('assignment-rules')->assertNotFound();
        Livewire::test('assignment-rules', ['companyId' => $this->lakeside->id])->assertStatus(419);

        foreach ([$foreign, $global] as $rule) {
            Livewire::test('assignment-rules', ['companyId' => $this->riverside->id])->call('turn', $rule->id, false)->assertNotFound();
            $this->assertTrue($rule->fresh()->is_active);
        }
    }

    public function test_a_learner_opens_only_their_own_training_in_the_open_company(): void
    {
        $learner = $this->member($this->riverside);
        $elsewhere = Enrollment::factory()->for($this->member($this->lakeside, user: $learner->user), 'member')->create();
        $colleague = Enrollment::factory()->for($this->member($this->riverside), 'member')->create();
        $this->actingAs($learner->user)->withSession(['company_id' => $this->riverside->id]);

        $this->get(route('dashboard'))->assertOk()->assertDontSee($elsewhere->course->title);
        $this->get(route('training', $elsewhere))->assertNotFound();
        $this->get(route('training', $colleague))->assertNotFound();

        foreach ([$elsewhere, $colleague] as $enrollment) {
            $lesson = Lesson::factory()->for(CourseSection::factory()->for($enrollment->course), 'section')->create();
            $this->get(route('training.lesson', [$enrollment, $lesson]))->assertNotFound();
        }

        $this->assertDatabaseCount('lesson_progress', 0);
        $this->get(route('company.enrollments'))->assertForbidden();
        Livewire::test('member-training', ['memberId' => $learner->id])->assertNotFound();
    }

    public function test_only_admins_open_role_requests(): void
    {
        foreach ([null, AccessRole::Learner] as $role) {
            $this->actingAs($this->member($this->riverside, $role)->user);

            $this->get(route('company.approvals'))->assertForbidden();
            Livewire::test('role-requests', ['companyId' => $this->riverside->id])->assertForbidden();
            $this->get(route('platform.approvals'))->assertNotFound();
        }
    }

    public function test_a_learner_cannot_open_invitations(): void
    {
        $this->actingAs($this->member($this->riverside)->user);

        $this->get(route('company.invitations'))->assertForbidden();
    }

    public function test_losing_the_manager_role_stops_an_open_invitations_page(): void
    {
        $manager = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $invitation = Invitation::factory()->for($this->riverside)->create();
        $this->actingAs($manager->user);
        $page = Livewire::test('pages::company.invitations');

        app(ChangeAccessRole::class)->revoke($manager, AccessRole::CompanyAdmin, by: null);

        $page->call('cancel', $invitation->id)->assertForbidden();
        $this->assertSame(InvitationStatus::Open, $invitation->fresh()->status);
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $this->actingAs($admin->user);

        Livewire::test('pages::company.people')->set('search', '%')->assertSee('Nobody found');
    }
}
