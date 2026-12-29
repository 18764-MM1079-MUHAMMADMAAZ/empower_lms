<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Actions\ChangePlatformAdmin;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class RolePagesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $riverside;

    private Company $lakeside;

    private User $adam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        [$this->riverside, $this->lakeside] = [Company::factory()->create(['name' => 'Riverside']), Company::factory()->create(['name' => 'Lakeside'])];
        // Adam runs Riverside and only learns at Lakeside.
        $this->adam = $this->member($this->riverside, AccessRole::CompanyAdmin, User::factory()->create(['name' => 'Adam Admin']))->user;
        $this->member($this->lakeside, user: $this->adam);
        $this->member($this->riverside, user: User::factory()->create(['name' => 'Lea Learner']));
    }

    public function test_the_pages_are_only_for_super_admins(): void
    {
        $urls = [route('platform.roles'), route('platform.permissions'), route('platform.role', 'company_admin')];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        foreach ($urls as $url) {
            $this->actingAs($this->adam)->withSession(['company_id' => $this->riverside->id])->get($url)->assertNotFound();
        }

        $this->actingAs($this->platformAdmin());

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('platform.role', 'nothing'))->assertNotFound();

        $this->actingAs($this->adam);
        Livewire::test('pages::platform.role', ['role' => 'company_admin'])->assertNotFound();
        Livewire::test('pages::platform.roles')->assertNotFound();
        Livewire::test('pages::platform.permissions')->assertNotFound();
    }

    public function test_the_roles_are_counted_by_practice(): void
    {
        $this->platformAdmin();
        $roles = app(RoleDirectory::class)->all();

        $this->assertSame(['super_admin' => 1, 'company_admin' => 1, 'learner' => 3], $roles->map->people->all());
        $this->assertSame([6, 6, 0], $roles->map(fn ($role): int => count($role->permissions))->values()->all());
    }

    public function test_what_is_shown_is_what_is_stored(): void
    {
        Role::findByName('company_admin')->revokePermissionTo('courses.manage');
        $roles = app(RoleDirectory::class)->all();

        $this->assertNotContains('courses.manage', $roles['company_admin']->permissions);
        Livewire::actingAs($this->platformAdmin())->test('pages::platform.roles')->assertSee(['Practice Admin', '5 of 6', 'Own training only']);
        Livewire::test('pages::platform.permissions')->assertSee(['Manage courses', 'courses.manage', 'Super Admin']);
    }

    public function test_a_role_lists_its_people_in_the_right_practice(): void
    {
        $this->actingAs($this->platformAdmin());
        $page = Livewire::test('pages::platform.role', ['role' => 'company_admin'])->assertSee(['Adam Admin', 'Riverside', 'Active'])->assertDontSee(['Lakeside', 'Lea Learner']);

        app(SuspendMembership::class)->handle($this->riverside->members()->where('user_id', $this->adam->id)->sole(), SuspensionReason::RemovedByCompany);
        $page->call('$refresh')->assertSee(['Adam Admin', 'Suspended']);
        $page->set('person', 'nobody')->assertSee('Nobody found')->set('person', '%')->assertSee('Nobody found');

        Livewire::test('pages::platform.role', ['role' => 'learner'])->assertSee(['Lea Learner', 'Lakeside'])->set('practice', 'lake')->assertSee('Adam Admin')->assertDontSee('Lea Learner');
    }

    public function test_a_super_admin_gives_and_removes_practice_admin(): void
    {
        $by = $this->platformAdmin();
        $lea = $this->riverside->members()->whereRelation('user', 'name', 'Lea Learner')->sole();
        $access = app(CompanyAccess::class);
        $page = Livewire::actingAs($by)->test('pages::platform.role', ['role' => 'company_admin'])->assertDontSee('Lea Learner')
            ->set('candidate', 'riverside')->assertSee('Lea Learner')
            ->call('give', $lea->id)->assertHasNoErrors()->assertSee('Lea Learner is now a Practice Admin of Riverside.')->assertDispatched('close-modal');

        $this->assertSame([AccessRole::CompanyAdmin], $access->rolesOf($lea));
        $this->assertSame(1, AuditLog::query()->where(['action' => 'access_role.granted', 'subject_id' => $lea->id, 'actor_id' => $by->id])->count());

        $page->call('give', $lea->id)->assertHasErrors('request');
        $page->call('remove', $lea->id)->assertSee('Lea Learner is a learner at Riverside now.');
        $this->assertSame([], $access->rolesOf($lea));
        $this->assertSame(1, AuditLog::query()->where(['action' => 'access_role.revoked', 'subject_id' => $lea->id, 'actor_id' => $by->id])->count());
    }

    public function test_giving_the_role_approves_a_waiting_request(): void
    {
        $lea = $this->riverside->members()->whereRelation('user', 'name', 'Lea Learner')->sole();
        $request = RoleRequest::factory()->for($lea, 'member')->create(['company_id' => $this->riverside->id, 'role' => AccessRole::CompanyAdmin->value]);

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.role', ['role' => 'company_admin'])->call('give', $lea->id)->assertHasNoErrors();
        $this->assertSame(RoleRequestStatus::Approved, $request->refresh()->status);
    }

    public function test_suspended_people_cannot_be_given_a_role(): void
    {
        $lea = $this->riverside->members()->whereRelation('user', 'name', 'Lea Learner')->sole();
        app(SuspendMembership::class)->handle($lea, SuspensionReason::RemovedByCompany);

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.role', ['role' => 'company_admin'])
            ->set('candidate', 'Lea')->assertSee('Nobody found who can get this role.')->call('give', $lea->id)->assertHasErrors('request');
        $this->assertSame([], app(CompanyAccess::class)->rolesOf($lea));
    }

    public function test_a_super_admin_gives_and_removes_super_admin_only_for_staff(): void
    {
        [$by, $access] = [$this->platformAdmin(), app(PlatformAccess::class)];
        $staff = User::factory()->create(['name' => 'Stella Staff']);
        ExternalIdentity::factory()->for($staff)->create(['is_staff' => true]);
        $page = Livewire::actingAs($by)->test('pages::platform.role', ['role' => 'super_admin']);

        $page->set('candidate', 'Adam')->assertDontSee('Adam Admin')->call('give', $this->adam->id)->assertHasErrors('request');
        $this->assertFalse(PlatformAdmin::query()->where('user_id', $this->adam->id)->exists());

        $page->set('candidate', 'Stella')->call('give', $staff->id)->assertHasNoErrors()->assertSee('Stella Staff is now a Super Admin.');
        $this->assertTrue($access->isAdmin($staff));

        $page->call('remove', PlatformAdmin::query()->where('user_id', $staff->id)->sole()->id)->assertSee('Stella Staff is no longer a Super Admin.');
        $this->assertFalse($access->isAdmin($staff));
        $this->assertSame($by->id, PlatformAdmin::query()->where('user_id', $staff->id)->sole()->revoked_by);

        // Never oneself, so somebody always stays.
        $page->call('remove', PlatformAdmin::query()->where('user_id', $by->id)->sole()->id)->assertForbidden();
        $this->assertTrue($access->isAdmin($by));
    }

    public function test_only_a_super_admin_changes_roles_even_with_the_page_open(): void
    {
        $lea = $this->riverside->members()->whereRelation('user', 'name', 'Lea Learner')->sole();
        $own = $this->riverside->members()->where('user_id', $this->adam->id)->sole();
        $by = $this->platformAdmin();
        $page = fn () => Livewire::actingAs($by)->test('pages::platform.role', ['role' => 'company_admin']);
        [$giving, $removing] = [$page(), $page()];
        Livewire::test('pages::platform.role', ['role' => 'learner'])->assertDontSee('Add Learner')->call('remove', $lea->id)->assertNotFound();

        app(ChangePlatformAdmin::class)->revoke($by, by: null);
        $giving->call('give', $lea->id)->assertNotFound();
        $removing->call('remove', $own->id)->assertNotFound();
        $this->assertSame([], app(CompanyAccess::class)->rolesOf($lea));
        $this->assertSame([AccessRole::CompanyAdmin], app(CompanyAccess::class)->rolesOf($own));
    }

    public function test_a_super_admin_without_the_marketplace_is_marked(): void
    {
        $gone = $this->platformAdmin();
        $gone->forceFill(['name' => 'Gone Staff'])->save();
        $gone->externalIdentities()->update(['is_staff' => false]);

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.role', ['role' => 'super_admin'])->assertSee(['Gone Staff', 'Not confirmed by the Marketplace', 'Active', 'On the server']);
    }
}
