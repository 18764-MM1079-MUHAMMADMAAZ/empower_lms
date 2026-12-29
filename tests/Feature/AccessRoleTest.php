<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Actions\ChangePlatformAdmin;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class AccessRoleTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
    }

    private function assertRefused(Closure $change): void
    {
        $before = AuditLog::query()->count();

        try {
            $change();
        } catch (AuthorizationException) {
            $this->assertSame($before, AuditLog::query()->count());

            return;
        }

        $this->fail('The change was allowed.');
    }

    public function test_a_role_counts_in_its_own_company_only(): void
    {
        $access = app(CompanyAccess::class);
        $admin = $this->member($this->company, AccessRole::CompanyAdmin);
        $elsewhere = $this->member(Company::factory()->create(), user: $admin->user);

        $this->assertTrue($access->allows($admin->user, $this->company->id, CompanyPermission::ManageRoles));
        $this->assertFalse($access->allows($admin->user, $elsewhere->company_id, CompanyPermission::ViewMembers));
        $this->assertTrue($access->allows($admin->user, $this->company->id, CompanyPermission::ManageRoles), 'Asking about another company must leave nothing behind.');
        $this->assertSame([AccessRole::CompanyAdmin], $access->rolesOf($admin));
        $this->assertSame([], $access->rolesOf($elsewhere));
        $this->assertNull(getPermissionsTeamId());
    }

    public function test_another_company_already_set_or_loaded_does_not_leak_into_the_answer(): void
    {
        $access = app(CompanyAccess::class);
        $admin = $this->member($this->company, AccessRole::CompanyAdmin);
        $elsewhere = $this->member(Company::factory()->create(), user: $admin->user);

        setPermissionsTeamId($this->company->id);
        $admin->user->load('roles');
        $this->assertFalse($access->allows($admin->user, $elsewhere->company_id, CompanyPermission::ViewMembers));
        $this->assertSame($this->company->id, getPermissionsTeamId());

        setPermissionsTeamId($elsewhere->company_id);
        $admin->user->load('roles');
        $this->assertTrue($access->allows($admin->user, $this->company->id, CompanyPermission::ViewMembers));
    }

    public function test_each_role_has_only_its_company_wide_permissions(): void
    {
        $allowed = [];

        foreach (AccessRole::cases() as $role) {
            $user = $this->member($this->company, $role)->user;
            $allowed[$role->value] = array_values(array_filter(CompanyPermission::cases(), fn ($permission) => app(CompanyAccess::class)->allows($user, $this->company->id, $permission)));
        }

        $this->assertSame([
            'company_admin' => CompanyPermission::cases(),
            'learner' => [],
        ], $allowed);
    }

    public function test_a_suspended_admin_can_do_nothing_but_keeps_the_role(): void
    {
        $admin = $this->member($this->company, AccessRole::CompanyAdmin);
        app(SuspendMembership::class)->handle($admin, SuspensionReason::MarketplaceInactive);

        $this->assertFalse(app(CompanyAccess::class)->allows($admin->user, $this->company->id, CompanyPermission::ViewMembers));
        $this->assertSame([AccessRole::CompanyAdmin], app(CompanyAccess::class)->rolesOf($admin));
    }

    public function test_only_an_admin_of_that_company_changes_roles_and_never_their_own(): void
    {
        $roles = app(ChangeAccessRole::class);
        $admin = $this->member($this->company, AccessRole::CompanyAdmin);
        $manager = $this->member($this->company, AccessRole::Learner);
        $learner = $this->member($this->company);
        $outsideAdmin = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin);

        foreach ([$learner->user, $manager->user, $outsideAdmin->user] as $by) {
            $this->assertRefused(fn () => $roles->grant($learner, AccessRole::CompanyAdmin, $by));
        }
        $this->assertRefused(fn () => $roles->grant($manager, AccessRole::CompanyAdmin, $manager->user));
        $this->assertRefused(fn () => $roles->revoke($admin, AccessRole::CompanyAdmin, $admin->user));

        $roles->grant($learner, AccessRole::CompanyAdmin, $admin->user);
        $roles->grant($learner, AccessRole::CompanyAdmin, $admin->user);
        $this->assertSame(1, AuditLog::query()->where(['action' => 'access_role.granted', 'subject_id' => $learner->id, 'actor_id' => $admin->user_id])->count());

        $roles->revoke($learner, AccessRole::CompanyAdmin, $admin->user);
        $this->assertSame([], app(CompanyAccess::class)->rolesOf($learner));
    }

    public function test_a_platform_admin_needs_the_grant_and_the_staff_claim(): void
    {
        $access = app(PlatformAccess::class);
        $admin = $this->platformAdmin();

        $this->assertTrue($access->isAdmin($admin));
        $this->assertTrue(app(CompanyAccess::class)->allows($admin, $this->company->id, CompanyPermission::ManageRoles));
        $this->assertFalse($access->isAdmin($this->platformAdmin(isStaff: false)));
        $this->assertFalse($access->isAdmin($this->member($this->company, AccessRole::CompanyAdmin)->user));

        $admin->forceFill(['status' => UserStatus::Blocked])->save();
        $this->assertFalse($access->isAdmin($admin));
    }

    public function test_only_platform_admins_open_the_platform_pages(): void
    {
        $this->actingAs($this->member($this->company, AccessRole::CompanyAdmin)->user)->get(route('platform.companies'))->assertNotFound();
        $this->actingAs($this->platformAdmin())->get(route('platform.companies'))->assertOk()->assertSee($this->company->name);
        $this->get(route('companies.choose'))->assertRedirect(route('platform.overview'));
        $this->get(route('platform.overview'))->assertOk()->assertSee(route('platform.companies'));
    }

    public function test_platform_admins_are_changed_by_other_platform_admins(): void
    {
        $platform = app(ChangePlatformAdmin::class);
        [$first, $second] = [$this->platformAdmin(), $this->platformAdmin()];
        $user = User::factory()->create();

        $this->assertRefused(fn () => $platform->grant($user, $user));
        $this->assertRefused(fn () => $platform->revoke($first, $first));

        $platform->revoke($second, $first);
        $this->assertFalse(app(PlatformAccess::class)->isAdmin($second));
        $platform->grant($second, $first);
        $this->assertTrue(app(PlatformAccess::class)->isAdmin($second));
    }

    public function test_the_first_platform_admin_is_granted_from_the_console(): void
    {
        $this->artisan('lms:grant-platform-admin', ['marketplace-user-id' => '7'])->assertFailed();
        $this->assertDatabaseEmpty('users');

        $arguments = ['marketplace-user-id' => '7', '--name' => 'Sam Staff', '--email' => 'sam@empower.test'];
        $this->artisan('lms:grant-platform-admin', $arguments)->assertSuccessful();
        $this->artisan('lms:grant-platform-admin', $arguments)->assertSuccessful();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('platform_admins', 1);
        $this->assertFalse(app(PlatformAccess::class)->isAdmin(User::query()->sole()), 'Not before the Marketplace says they are staff.');
    }

    public function test_the_audit_log_cannot_be_changed(): void
    {
        $this->member($this->company, AccessRole::CompanyAdmin);
        $entry = AuditLog::query()->sole();

        foreach (['update' => fn () => DB::table('audit_logs')->update(['action' => 'x']), 'delete' => fn () => DB::table('audit_logs')->delete()] as $change) {
            try {
                $change();
                $this->fail('The database allowed it.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('cannot be changed', $e->getMessage());
            }
        }

        $this->expectException(LogicException::class);
        $entry->delete();
    }

    public function test_users_cannot_be_deleted(): void
    {
        $this->expectException(LogicException::class);

        User::factory()->create()->delete();
    }

    public function test_former_company_managers_become_company_admins(): void
    {
        $both = $this->member($this->company, AccessRole::CompanyAdmin);
        $manager = $this->member($other = Company::factory()->create());
        $former = DB::table('roles')->insertGetId(['name' => 'company_manager', 'guard_name' => 'web']);

        foreach ([$both, $manager] as $member) {
            DB::table('model_has_roles')->insert(['role_id' => $former, 'model_type' => $member->user->getMorphClass(), 'model_id' => $member->user_id, 'company_id' => $member->company_id]);
        }

        (require database_path('migrations/2026_12_29_090000_merge_company_manager_into_company_admin.php'))->up();

        foreach ([$both, $manager] as $member) {
            $this->assertSame([AccessRole::CompanyAdmin], app(CompanyAccess::class)->rolesOf($member));
        }

        $this->assertDatabaseMissing('roles', ['name' => 'company_manager']);
        $this->assertNotNull($other->fresh()->initial_admin_assigned_at);
    }

    public function test_holders_of_a_former_role_become_learners(): void
    {
        $office = $this->member($this->company);
        $former = DB::table('roles')->insertGetId(['name' => 'office_manager', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['role_id' => $former, 'model_type' => $office->user->getMorphClass(), 'model_id' => $office->user_id, 'company_id' => $office->company_id]);
        [$waiting, $decided] = array_map(fn (RoleRequestStatus $status): RoleRequest => RoleRequest::factory()->for($office, 'member')->create(['role' => 'office_manager', 'status' => $status]), [RoleRequestStatus::Pending, RoleRequestStatus::Rejected]);

        $migration = require database_path('migrations/2026_12_29_140000_keep_only_practice_admins_and_learners.php');
        $migration->down();
        $migration->up();

        $this->assertDatabaseMissing('roles', ['name' => 'office_manager']);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $office->user_id]);
        $this->assertSame([RoleRequestStatus::Cancelled, RoleRequestStatus::Rejected], [$waiting->fresh()->status, $decided->fresh()->status]);
        $this->actingAs($office->user)->get(route('access'))->assertOk()->assertSee('Office Manager');
    }
}
