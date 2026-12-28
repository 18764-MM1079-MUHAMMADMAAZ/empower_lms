<?php

namespace Tests\Feature;

use App\Modules\Approvals\Actions\RequestAccessRole;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Actions\LiftSuspension;
use App\Modules\Companies\Actions\ManageMembership;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Services\CompanyAccess;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class ManageMemberTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $admin;

    private CompanyMember $manager;

    private CompanyMember $learner;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin);
        $this->manager = $this->member($this->company, AccessRole::CompanyManager);
        $this->learner = $this->member($this->company);
    }

    private function page(CompanyMember $by, CompanyMember $of): Testable
    {
        $this->actingAs($by->user)->withSession(['company_id' => $by->company_id]);

        return Livewire::test('pages::company.person', ['member' => $of]);
    }

    /** @return list<AccessRole> */
    private function roles(CompanyMember $member): array
    {
        return app(CompanyAccess::class)->rolesOf($member);
    }

    public function test_a_manager_suspends_and_reactivates_someone(): void
    {
        $this->page($this->manager, $this->learner)->call('suspend')->assertSee('is suspended')->assertSee('Suspended by the practice');
        $this->assertFalse($this->learner->fresh()->isActive());
        $this->actingAs($this->learner->user)->get(route('dashboard'))->assertRedirect(route('companies.choose'));
        $this->get(route('companies.choose'))->assertSee('Your access is suspended')->assertSee('Riverside');

        $this->page($this->manager, $this->learner)->call('reactivate')->assertSee('is active again');

        $this->actingAs($this->learner->user)->get(route('dashboard'))->assertOk();
        $this->assertDatabaseHas('membership_suspensions', ['company_member_id' => $this->learner->id, 'started_by' => $this->manager->user_id, 'ended_by' => $this->manager->user_id]);
    }

    public function test_a_marketplace_reactivation_does_not_undo_the_practices_decision(): void
    {
        app(SuspendMembership::class)->handle($this->learner, SuspensionReason::MarketplaceInactive);
        $this->page($this->manager, $this->learner)->call('suspend');

        app(LiftSuspension::class)->handle($this->learner, SuspensionReason::MarketplaceInactive);

        $this->assertFalse($this->learner->fresh()->isActive());
    }

    public function test_a_practice_cannot_lift_a_suspension_from_elsewhere(): void
    {
        app(SuspendMembership::class)->handle($this->learner, SuspensionReason::BlockedByPlatform);
        $this->page($this->manager, $this->learner)->call('suspend')->call('reactivate')->assertSee('stays suspended for another reason')->assertSee('Suspended by Empower');

        $this->assertFalse($this->learner->fresh()->isActive());
    }

    public function test_suspension_keeps_the_roles_and_the_other_practices(): void
    {
        $elsewhere = $this->member(Company::factory()->create(['name' => 'Lakeside']), AccessRole::CompanyManager, $this->manager->user);

        $this->page($this->admin, $this->manager)->call('suspend');

        $this->assertSame([AccessRole::CompanyManager], $this->roles($this->manager));
        $this->actingAs($this->manager->user)->withSession(['company_id' => $elsewhere->company_id]);
        $this->get(route('company.people'))->assertOk()->assertSee('Lakeside');
        $this->get(route('company.person', $this->learner))->assertNotFound();
    }

    public function test_nobody_suspends_themselves_and_a_manager_does_not_suspend_an_admin(): void
    {
        $this->page($this->manager, $this->admin)->assertDontSee('wire:click="suspend"', false)->call('suspend')->assertForbidden();
        $this->page($this->manager, $this->manager)->assertDontSee('wire:click="suspend"', false)->call('suspend')->assertForbidden();
        $this->page($this->admin, $this->admin)->call('suspend')->assertForbidden();

        app(SuspendMembership::class)->handle($this->admin, SuspensionReason::RemovedByCompany);
        $this->page($this->manager, $this->admin)->call('reactivate')->assertForbidden();

        $this->assertDatabaseCount('membership_suspensions', 1);
    }

    public function test_a_learner_and_a_stranger_cannot_suspend(): void
    {
        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin);

        foreach ([$this->learner, $stranger] as $by) {
            try {
                app(ManageMembership::class)->suspend($this->manager, $by->user);
                $this->fail('The suspension was accepted.');
            } catch (AuthorizationException) {
                $this->assertTrue($this->manager->fresh()->isActive());
            }
        }
    }

    public function test_an_admin_gives_and_removes_a_role(): void
    {
        $this->page($this->admin, $this->learner)->set('role', 'company_manager')->call('giveRole')->assertHasNoErrors()->assertSee('is now Company Manager');
        $this->assertSame([AccessRole::CompanyManager], $this->roles($this->learner));

        $this->page($this->admin, $this->learner)->call('removeRole', 'company_manager')->assertSee('is no longer Company Manager');
        $this->assertSame([], $this->roles($this->learner));
        $this->assertDatabaseHas('audit_logs', ['action' => 'access_role.revoked', 'actor_id' => $this->admin->user_id]);
    }

    public function test_only_another_admin_changes_roles(): void
    {
        $this->page($this->manager, $this->learner)->assertDontSee('Access roles')->set('role', 'company_manager')->call('giveRole')->assertForbidden();
        $this->page($this->manager, $this->admin)->call('removeRole', 'company_admin')->assertForbidden();
        $this->page($this->admin, $this->admin)->assertDontSee('Access roles')->call('removeRole', 'company_admin')->assertForbidden();

        $this->assertSame([[AccessRole::CompanyAdmin], []], [$this->roles($this->admin), $this->roles($this->learner)]);
    }

    public function test_a_role_needs_an_active_person_and_a_page_that_uses_it(): void
    {
        $page = $this->page($this->admin, $this->learner)->set('role', 'instructor')->call('giveRole')->assertHasErrors('role');
        app(SuspendMembership::class)->handle($this->learner, SuspensionReason::MarketplaceInactive);

        $page->set('role', 'company_manager')->call('giveRole')->assertHasErrors('role');

        $this->assertSame([], $this->roles($this->learner));
    }

    public function test_giving_a_requested_role_settles_the_request(): void
    {
        app(RequestAccessRole::class)->handle($this->learner, AccessRole::CompanyAdmin, 'I run the office.');

        $this->page($this->admin, $this->learner)->set('role', 'company_admin')->call('giveRole')->assertHasNoErrors();

        $this->assertSame(RoleRequestStatus::Approved, RoleRequest::query()->sole()->status);
        $this->assertSame([AccessRole::CompanyAdmin], $this->roles($this->learner));
    }
}
