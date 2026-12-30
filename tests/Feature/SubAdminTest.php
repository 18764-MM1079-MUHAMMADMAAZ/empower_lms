<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Approvals\Actions\DecideRoleRequest;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Certificates\Actions\ManageCertificateDesign;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeAvailability;
use App\Modules\Courses\Actions\DeleteCourse;
use App\Modules\Courses\Actions\ManageCourse;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Actions\StartReconciliation;
use App\Modules\Integrations\Moodle\Actions\StartImport;
use App\Modules\Paths\Actions\ManagePath;
use App\Modules\Policies\Actions\ManagePolicy;
use App\Modules\Quizzes\Actions\ChangeQuizSettings;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Actions\ChangePlatformAdmin;
use App\Modules\Roles\Actions\ManageSubAdmin;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Models\SubAdmin;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class SubAdminTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    /** Whoever adds a Platform page decides here that no sub-admin can ever have it. */
    private const array ONLY_SUPER_ADMINS = ['platform.permissions', 'platform.role', 'platform.roles', 'platform.sub-admin', 'platform.sub-admin.new', 'platform.sub-admins'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_every_platform_page_belongs_to_a_permission_or_to_super_admins(): void
    {
        $closed = $this->platformRoutes()->filter(fn (string $name): bool => PlatformPermission::ofRoute($name) === null)->sort()->values()->all();

        $this->assertSame(self::ONLY_SUPER_ADMINS, $closed);

        foreach (PlatformPermission::cases() as $permission) {
            $this->assertTrue(Route::has($permission->route()), $permission->value);
        }
    }

    public function test_each_permission_opens_its_own_pages_and_no_others(): void
    {
        $user = $this->subAdmin(PlatformPermission::Overview);
        $company = Company::factory()->create();
        $course = Course::factory()->create(['status' => CourseStatus::Published]);
        $details = [
            route('platform.company', $company) => PlatformPermission::Companies,
            route('platform.course', $course) => PlatformPermission::Courses,
            route('platform.course.preview', $course) => PlatformPermission::Courses,
            route('platform.certificate', app(ManageCertificateDesign::class)->create('Plain', null)) => PlatformPermission::Certificates,
            route('platform.role', 'company_admin') => null,
            route('platform.sub-admin', SubAdmin::query()->sole()) => null,
        ];
        $pages = $this->platformRoutes()->reject(fn (string $name): bool => str_contains((string) Route::getRoutes()->getByName($name)?->uri(), '{') || $name === 'platform.import.tool')
            ->mapWithKeys(fn (string $name): array => [route($name) => PlatformPermission::ofRoute($name)])->all();
        $this->actingAs($user);

        foreach (PlatformPermission::cases() as $given) {
            SubAdmin::query()->update(['permissions' => json_encode([$given->value])]);

            foreach ([...$pages, ...$details] as $url => $needed) {
                $this->assertSame($needed === $given ? 200 : 404, $this->get($url)->status(), "{$given->value} at {$url}");
            }
        }
    }

    public function test_the_menu_and_the_first_page_follow_the_permissions(): void
    {
        $user = $this->subAdmin(PlatformPermission::Policies, PlatformPermission::Courses);

        $this->actingAs($user)->get(route('companies.choose'))->assertRedirect(route('platform.courses'));
        $html = $this->get(route('platform.courses'))->assertOk()->assertSee(['Welcome to the platform', 'data-tour-auto'], false)->getContent();
        preg_match_all('#href="[^"]*/platform/([a-z-]+)"#', $html, $links);
        $this->assertSame(['courses', 'policies'], array_values(array_unique($links[1])));
    }

    public function test_pages_do_not_link_to_what_is_closed(): void
    {
        $company = Company::factory()->create();
        $this->member($company);
        Course::factory()->create(['status' => CourseStatus::Published]);
        $urls = [route('platform.overview'), route('platform.companies'), route('platform.company', $company), route('platform.system'), route('platform.policies')];
        $this->actingAs($this->subAdmin(PlatformPermission::Overview, PlatformPermission::Companies, PlatformPermission::System, PlatformPermission::Policies));

        foreach ($urls as $url) {
            preg_match_all('#href="[^"]*/platform/([a-z-]+)#', $this->get($url)->assertOk()->getContent(), $links);
            $this->assertSame([], array_values(array_diff($links[1], ['overview', 'companies', 'system', 'policies'])), $url);
        }
    }

    public function test_actions_ask_for_the_permission_themselves(): void
    {
        [$company, $course] = [Company::factory()->create(), Course::factory()->create()];
        /** @var array<string, array{list<PlatformPermission>, Closure(User): mixed}> $actions */
        $actions = [
            'create a course' => [[PlatformPermission::Courses], fn (User $by) => app(ManageCourse::class)->create(null, 'New', $by)],
            'offer a course to all' => [[PlatformPermission::Courses], fn (User $by) => app(ChangeAvailability::class)->setDefault($course, true, $by)],
            'assign a course' => [[PlatformPermission::Companies, PlatformPermission::Courses], fn (User $by) => app(ChangeAvailability::class)->setFor($course, $company, true, null, null, $by)],
            'delete a course' => [[PlatformPermission::Courses], fn (User $by) => app(DeleteCourse::class)->handle(Course::factory()->create(), $by)],
            'set quiz rules' => [[PlatformPermission::Courses], fn (User $by) => app(ChangeQuizSettings::class)->handle('3', $by)],
            'create a path' => [[PlatformPermission::Paths], fn (User $by) => app(ManagePath::class)->create(null, 'New staff', $by)],
            'create a policy' => [[PlatformPermission::Policies], fn (User $by) => app(ManagePolicy::class)->create(null, 'Conduct', $by)],
        ];

        foreach (PlatformPermission::cases() as $given) {
            $user = $this->subAdmin($given);

            foreach ($actions as $name => [$enough, $action]) {
                $this->assertSame(in_array($given, $enough, true), $this->isAllowed(fn () => $action($user)), "{$given->value}: {$name}");
            }

            $this->assertSame($given === PlatformPermission::Reports, app(ReportAccess::class)->kinds($user, null) !== []);
        }
    }

    public function test_the_connection_and_the_import_are_closed_without_their_permission(): void
    {
        $user = $this->subAdmin(...array_filter(PlatformPermission::cases(), fn (PlatformPermission $permission): bool => ! in_array($permission, [PlatformPermission::Import, PlatformPermission::Reconciliation, PlatformPermission::Banners], true)));

        $this->assertFalse($this->isAllowed(fn () => app(StartReconciliation::class)->handle($user, true)));
        $this->assertFalse($this->isAllowed(fn () => app(StartImport::class)->handle($user, null, true)));
        Livewire::actingAs($user)->test('pages::platform.banners')->assertNotFound();
    }

    public function test_a_page_that_is_open_closes_when_the_permission_is_taken_away(): void
    {
        [$user, $by] = [$this->subAdmin(PlatformPermission::Courses, PlatformPermission::Reports), $this->platformAdmin()];
        $course = Course::factory()->create();
        $page = Livewire::actingAs($user)->test('pages::platform.courses')->assertOk();

        app(ManageSubAdmin::class)->change(SubAdmin::query()->sole(), ['reports'], $by);
        $page->call('delete', $course->id)->assertNotFound();
        $this->assertModelExists($course);
        $this->get(route('platform.reports'))->assertOk();

        app(ManageSubAdmin::class)->revoke(SubAdmin::query()->sole(), $by);
        $this->get(route('platform.reports'))->assertNotFound();
    }

    public function test_a_sub_admin_has_no_right_inside_a_practice(): void
    {
        $company = Company::factory()->create();
        $user = $this->subAdmin(...PlatformPermission::cases());

        foreach (CompanyPermission::cases() as $permission) {
            $this->assertFalse(app(CompanyAccess::class)->allows($user, $company->id, $permission), $permission->value);
        }

        $this->actingAs($user)->withSession(['company_id' => $company->id])->get(route('company.people'))->assertRedirect(route('companies.choose'));
    }

    public function test_role_requests_are_decided_with_their_permission(): void
    {
        $company = Company::factory()->create();
        [$member, $access, $decide] = [$this->member($company), app(CompanyAccess::class), app(DecideRoleRequest::class)];
        $request = RoleRequest::factory()->for($member, 'member')->create(['company_id' => $company->id, 'role' => AccessRole::CompanyAdmin->value]);

        $this->assertFalse($this->isAllowed(fn () => $decide->approve($request, $this->subAdmin(PlatformPermission::Companies))));
        $user = $this->subAdmin(PlatformPermission::Approvals);
        $decide->approve($request, $user);
        $this->assertSame(RoleRequestStatus::Approved, $request->refresh()->status);
        $this->assertSame([AccessRole::CompanyAdmin], $access->rolesOf($member));

        // They answer requests. Taking a role away is not part of that, and neither is their own request.
        $this->assertFalse($this->isAllowed(fn () => app(ChangeAccessRole::class)->revoke($member, AccessRole::CompanyAdmin, $user)));
        $own = RoleRequest::factory()->for($this->member($company, user: $user), 'member')->create(['company_id' => $company->id, 'role' => AccessRole::CompanyAdmin->value]);
        $this->assertFalse($this->isAllowed(fn () => $decide->approve($own, $user)));
    }

    public function test_only_those_who_look_after_a_page_hear_about_it(): void
    {
        $access = app(PlatformAccess::class);
        [$admin, $user] = [$this->platformAdmin(), $this->subAdmin(PlatformPermission::Setups)];

        $this->assertTrue($access->peopleWith(PlatformPermission::Setups)->contains($user));
        $this->assertFalse($access->peopleWith(PlatformPermission::Events)->contains($user));
        $this->assertTrue($access->peopleWith(PlatformPermission::Events)->contains($admin));
    }

    public function test_a_super_admin_adds_changes_and_removes_a_sub_admin(): void
    {
        [$by, $staff, $access] = [$this->platformAdmin(), User::factory()->create(['name' => 'Stella Staff']), app(PlatformAccess::class)];
        ExternalIdentity::factory()->for($staff)->create(['is_staff' => true]);
        $learner = $this->member(Company::factory()->create(), user: User::factory()->create(['name' => 'Lea Learner']))->user;

        $page = Livewire::actingAs($by)->test('pages::platform.sub-admin')->assertSee('Stella Staff')->assertDontSee(['Lea Learner', $by->email]);
        $page->call('save')->assertHasErrors('person')->set('person', $learner->id)->set('chosen', ['courses'])->call('save')->assertHasErrors('person');
        $page->set('person', $staff->id)->set('chosen', [])->call('save')->assertHasErrors('chosen')->set('chosen', ['courses', 'roles'])->call('save')->assertHasErrors('chosen');
        $this->assertDatabaseEmpty('sub_admins');

        $page->set('chosen', ['reports', 'courses', 'courses'])->call('save')->assertHasNoErrors()->assertRedirect(route('platform.sub-admins'));
        $this->assertSame([PlatformPermission::Reports, PlatformPermission::Courses], $access->permissions($staff));
        $this->assertFalse($access->isAdmin($staff));

        $grant = SubAdmin::query()->sole();
        Livewire::test('pages::platform.sub-admins')->assertSee(['Stella Staff', '2 of 18 pages', 'All reports, Global courses', 'Active']);
        Livewire::test('pages::platform.sub-admin', ['subAdmin' => $grant])->assertSet('chosen', ['reports', 'courses'])->set('chosen', ['audit'])->call('save')->assertHasNoErrors();
        $this->assertSame([PlatformPermission::Audit], $access->permissions($staff));

        Livewire::test('pages::platform.sub-admins')->call('remove', $grant->id)->assertSee('Stella Staff is no longer a sub-admin.');
        $this->assertSame([], $access->permissions($staff));
        $this->assertSame($by->id, $grant->refresh()->revoked_by);
        $this->assertSame(['sub_admin.granted', 'sub_admin.changed', 'sub_admin.revoked'], AuditLog::query()->where(['actor_id' => $by->id, 'subject_id' => $staff->id])->orderBy('id')->pluck('action')->map(fn ($action): string => $action->value)->all());
        $this->get(route('platform.sub-admin', $grant))->assertNotFound();
    }

    public function test_someone_new_is_added_by_marketplace_id_and_waits_for_the_marketplace(): void
    {
        $by = $this->platformAdmin();
        $client = $this->member(Company::factory()->create())->user;
        ExternalIdentity::factory()->for($client)->create(['external_user_id' => '55']);
        $page = Livewire::actingAs($by)->test('pages::platform.sub-admin')->set('source', 'new')->set('chosen', ['courses'])->call('save')->assertHasErrors(['marketplaceId', 'name', 'email']);

        $page->set('name', ' Nick New ')->set('marketplaceId', '55')->set('email', 'nick@empower.test')->call('save')->assertHasErrors('marketplaceId');
        $page->set('marketplaceId', '77')->set('email', $client->email)->call('save')->assertHasErrors('email');
        $this->assertDatabaseEmpty('sub_admins');
        $page->set('email', 'Nick@Empower.test')->call('save')->assertHasNoErrors();

        $user = User::query()->where('email', 'nick@empower.test')->sole();
        $this->assertSame('Nick New', $user->name);
        $this->assertSame([], app(PlatformAccess::class)->permissions($user), 'Not before the Marketplace says they are staff.');
        Livewire::test('pages::platform.sub-admins')->assertSee('Not confirmed by the Marketplace');
        $page->call('save')->assertHasErrors('marketplaceId');

        $user->externalIdentities()->update(['is_staff' => true]);
        $this->assertSame([PlatformPermission::Courses], app(PlatformAccess::class)->permissions($user));
    }

    public function test_a_sub_admin_cannot_raise_anyone(): void
    {
        $user = $this->subAdmin(...PlatformPermission::cases());
        [$own, $manage] = [SubAdmin::query()->sole(), app(ManageSubAdmin::class)];
        $staff = User::factory()->create();
        ExternalIdentity::factory()->for($staff)->create(['is_staff' => true]);

        $this->assertFalse($this->isAllowed(fn () => $manage->add($staff, ['courses'], $user)));
        $this->assertFalse($this->isAllowed(fn () => $manage->addByMarketplaceId('88', 'A', 'a@empower.test', ['courses'], $user)));
        $this->assertFalse($this->isAllowed(fn () => $manage->change($own, ['courses'], $user)));
        $this->assertFalse($this->isAllowed(fn () => $manage->revoke($own, $user)));
        $this->assertFalse($this->isAllowed(fn () => app(ChangePlatformAdmin::class)->revoke(PlatformAdmin::query()->with('user')->firstOrFail()->user, $user)));

        foreach (['pages::platform.sub-admins', 'pages::platform.sub-admin', 'pages::platform.roles', 'pages::platform.permissions'] as $page) {
            Livewire::actingAs($user)->test($page)->assertNotFound();
        }
    }

    public function test_becoming_super_admin_ends_the_smaller_right(): void
    {
        [$user, $change, $access] = [$this->subAdmin(PlatformPermission::Courses), app(ChangePlatformAdmin::class), app(PlatformAccess::class)];

        $change->grant($user);
        $this->assertCount(count(PlatformPermission::cases()), $access->permissions($user));
        $change->revoke($user, by: null);
        $this->assertSame([], $access->permissions($user));
    }

    public function test_the_marketplace_can_end_it(): void
    {
        $user = $this->subAdmin(PlatformPermission::Courses);

        foreach ([['is_staff' => false], ['is_active' => false], ['lms_access' => false]] as $change) {
            $user->externalIdentities()->update(['is_staff' => true, 'is_active' => true, 'lms_access' => true]);
            $this->assertTrue(app(PlatformAccess::class)->allows($user, PlatformPermission::Courses));
            $user->externalIdentities()->update($change);
            $this->assertFalse(app(PlatformAccess::class)->allows($user, PlatformPermission::Courses));
        }
    }

    private function platformRoutes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->map(fn (RouteDefinition $route): ?string => $route->getName())->filter(fn (?string $name): bool => str_starts_with((string) $name, 'platform.'))->values();
    }

    /** @param  Closure(): mixed  $action */
    private function isAllowed(Closure $action): bool
    {
        try {
            $action();

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }
}
