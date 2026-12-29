<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\AccessRole;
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

    public function test_a_super_admin_without_the_marketplace_is_marked(): void
    {
        $gone = $this->platformAdmin();
        $gone->forceFill(['name' => 'Gone Staff'])->save();
        $gone->externalIdentities()->update(['is_staff' => false]);

        Livewire::actingAs($this->platformAdmin())->test('pages::platform.role', ['role' => 'super_admin'])->assertSee(['Gone Staff', 'Not confirmed by the Marketplace', 'Active', 'On the server']);
    }
}
