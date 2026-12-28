<?php

namespace Tests\Feature;

use App\Modules\Approvals\Actions\DecideRoleRequest;
use App\Modules\Approvals\Actions\RequestAccessRole;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Approvals\Models\RoleRequestApproval;
use App\Modules\Approvals\Notifications\RoleRequestDecided;
use App\Modules\Approvals\Notifications\RoleRequestWaiting;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Models\TrainingRole;
use App\Modules\Roles\Services\CompanyAccess;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class RoleRequestTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $admin;

    private CompanyMember $learner;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['external_practice_id' => '1011163']);
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin);
        $this->learner = $this->member($this->company);
    }

    private function request(AccessRole $role = AccessRole::CompanyAdmin, ?CompanyMember $member = null): RoleRequest
    {
        return app(RequestAccessRole::class)->handle($member ?? $this->learner, $role, 'I run the front desk.');
    }

    /** @return list<AccessRole> */
    private function roles(?CompanyMember $member = null): array
    {
        return app(CompanyAccess::class)->rolesOf($member ?? $this->learner);
    }

    /** @param  class-string<\Throwable>  $exception */
    private function assertUndecided(RoleRequest $request, string $exception, Closure $decision): void
    {
        try {
            $decision(app(DecideRoleRequest::class));
            $this->fail('The decision was accepted.');
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exception, $e);
        }

        $this->assertSame(RoleRequestStatus::Pending, $request->fresh()->status);
        $this->assertDatabaseEmpty('role_request_approvals');
        Notification::assertNotSentTo($request->member->user, RoleRequestDecided::class);
    }

    public function test_someone_asks_and_an_admin_approves(): void
    {
        $this->actingAs($this->learner->user)->get(route('access'))->assertOk()->assertSee('Learner');
        Livewire::test('pages::access')->set(['role' => 'company_admin', 'reason' => 'I run the front desk.'])->call('ask')
            ->assertHasNoErrors()->assertSee('Waiting');
        Notification::assertSentTo($this->admin->user, RoleRequestWaiting::class);
        $this->assertSame([], $this->roles());
        $this->get(route('company.people'))->assertForbidden();
        $request = RoleRequest::query()->sole();

        $this->actingAs($this->admin->user)->get(route('company.approvals'))->assertOk()->assertSee($this->learner->user->name);
        Livewire::test('role-requests', ['companyId' => $this->company->id])
            ->call('review', $request->id)->assertSee('I run the front desk.')->assertSee('Learner')
            ->set('comments', 'Welcome aboard')->call('approve')->assertHasNoErrors()
            ->assertSee('Nothing to decide')->assertSee('Welcome aboard');

        $this->assertSame([AccessRole::CompanyAdmin], $this->roles());
        $decision = RoleRequestApproval::query()->sole();
        $this->assertSame([$request->id, $this->admin->user_id, RoleRequestStatus::Approved, 'Welcome aboard'], [$decision->role_request_id, $decision->approver_id, $decision->decision, $decision->comments]);
        Notification::assertSentTo($this->learner->user, fn (RoleRequestDecided $mail): bool => $mail->isApproved);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_request.approved', 'actor_id' => $this->admin->user_id, 'company_id' => $this->company->id]);
    }

    public function test_declining_gives_nothing_and_the_person_can_read_why(): void
    {
        $request = $this->request(AccessRole::OfficeManager);

        Livewire::actingAs($this->admin->user)->test('role-requests', ['companyId' => $this->company->id])
            ->call('review', $request->id)->set('comments', 'Not needed')->call('reject')->assertHasNoErrors();

        $this->assertSame([], $this->roles());
        Notification::assertSentTo($this->learner->user, fn (RoleRequestDecided $mail): bool => ! $mail->isApproved);
        Livewire::actingAs($this->learner->user)->test('pages::access')->assertSee('Declined')->assertSee('Not needed');
        $this->assertNotNull($this->request(AccessRole::OfficeManager));
    }

    public function test_nobody_decides_their_own_request(): void
    {
        // Managers may ask too, and may have become admin by the time they look at the list.
        $request = $this->request();
        app(ChangeAccessRole::class)->grant($this->learner, AccessRole::CompanyAdmin, by: null);

        $this->assertUndecided($request, AuthorizationException::class, fn (DecideRoleRequest $decide) => $decide->approve($request, $this->learner->user));
        $this->assertUndecided($request, AuthorizationException::class, fn (DecideRoleRequest $decide) => $decide->reject($request, $this->learner->user));
        Livewire::actingAs($this->learner->user)->test('role-requests', ['companyId' => $this->company->id])
            ->call('review', $request->id)->assertSee('This is your own request')->call('approve')->assertForbidden();
    }

    public function test_only_a_current_admin_of_the_practice_decides(): void
    {
        $request = $this->request();
        $manager = $this->member($this->company, AccessRole::CompanyManager);
        $elsewhere = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin);
        app(SuspendMembership::class)->handle($this->admin, SuspensionReason::RemovedByCompany);

        foreach ([$manager, $elsewhere, $this->admin, $this->member($this->company)] as $member) {
            $this->assertUndecided($request, AuthorizationException::class, fn (DecideRoleRequest $decide) => $decide->approve($request, $member->user));
            $this->assertUndecided($request, AuthorizationException::class, fn (DecideRoleRequest $decide) => $decide->reject($request, $member->user));
        }
    }

    public function test_a_request_is_decided_once(): void
    {
        $request = $this->request();
        app(DecideRoleRequest::class)->reject($request, $this->admin->user);

        try {
            app(DecideRoleRequest::class)->approve($request, $this->admin->user);
            $this->fail('A second decision was accepted.');
        } catch (ValidationException) {
            $this->assertSame([], $this->roles());
            $this->assertDatabaseCount('role_request_approvals', 1);
        }
    }

    public function test_a_suspended_person_gets_no_role(): void
    {
        $request = $this->request();
        app(SuspendMembership::class)->handle($this->learner, SuspensionReason::MarketplaceInactive);

        $this->assertUndecided($request, ValidationException::class, fn (DecideRoleRequest $decide) => $decide->approve($request, $this->admin->user));
        $this->assertSame([], $this->roles());
    }

    public function test_only_the_person_can_withdraw_and_can_then_ask_again(): void
    {
        $request = $this->request();
        $this->assertUndecided($request, AuthorizationException::class, fn (DecideRoleRequest $decide) => $decide->cancel($request, $this->admin->user));

        Livewire::actingAs($this->learner->user)->test('pages::access')->call('withdraw', $request->id)->assertHasNoErrors()->assertSee('Withdrawn');

        $this->assertSame(RoleRequestStatus::Cancelled, $request->fresh()->status);
        $this->assertNotSame($request->id, $this->request()->id);
    }

    public function test_asking_twice_keeps_one_request_and_sends_one_email(): void
    {
        $this->assertSame($this->request()->id, $this->request()->id);

        Notification::assertSentTimes(RoleRequestWaiting::class, 1);
    }

    public function test_only_two_roles_can_be_requested_and_never_one_already_held(): void
    {
        Livewire::actingAs($this->learner->user)->test('pages::access')
            ->set(['role' => 'company_manager', 'reason' => 'Because I want it'])->call('ask')->assertHasErrors('role')
            ->set(['role' => 'company_admin', 'reason' => '   '])->call('ask')->assertHasErrors('reason');
        Livewire::actingAs($this->admin->user)->test('pages::access')->assertDontSee('Ask for more access');
        $this->assertNull(app(RequestAccessRole::class)->handle($this->admin, AccessRole::OfficeManager, 'Reason'));
        $this->assertDatabaseEmpty('role_requests');

        $this->expectException(InvalidArgumentException::class);
        $this->request(AccessRole::Instructor);
    }

    public function test_asking_again_and_again_is_limited(): void
    {
        $page = Livewire::actingAs($this->learner->user)->test('pages::access');

        foreach (range(1, 3) as $ignored) {
            $page->set(['role' => 'company_admin', 'reason' => 'Please let me'])->call('ask')->assertHasNoErrors()->call('withdraw', RoleRequest::query()->latest('id')->first()->id);
        }

        $page->set(['role' => 'company_admin', 'reason' => 'Please let me'])->call('ask')->assertHasErrors('role');
    }

    public function test_empower_decides_when_the_practice_has_no_active_admin(): void
    {
        app(SuspendMembership::class)->handle($this->admin, SuspensionReason::RemovedByCompany);
        $platformAdmin = $this->platformAdmin();
        $request = $this->request();
        Notification::assertSentTo($platformAdmin, RoleRequestWaiting::class);
        Notification::assertNotSentTo($this->admin->user, RoleRequestWaiting::class);

        $this->actingAs($platformAdmin)->get(route('platform.approvals'))->assertOk()->assertSee($this->company->name);
        Livewire::test('role-requests')->call('review', $request->id)->call('approve')->assertHasNoErrors();

        $this->assertSame([AccessRole::CompanyAdmin], $this->roles());
    }

    public function test_the_decision_history_cannot_be_changed(): void
    {
        app(DecideRoleRequest::class)->reject($this->request(), $this->admin->user);
        $decision = RoleRequestApproval::query()->sole();

        foreach ([fn () => $decision->forceFill(['comments' => 'x'])->save(), fn () => $decision->delete()] as $change) {
            try {
                $change();
                $this->fail('The history was changed.');
            } catch (LogicException) {
                $this->assertNull($decision->fresh()->comments);
            }
        }

        $this->expectException(QueryException::class);
        DB::table('role_request_approvals')->update(['comments' => 'x']);
    }

    /** @return array<string, array{array<string, mixed>, string, AccessRole|null}> */
    public static function newMembers(): array
    {
        return [
            'later talkEHR admin' => [['partner_is_admin' => true], 'provider', AccessRole::CompanyAdmin],
            'talkEHR Office Manager' => [['partner_role' => 'Office Manager'], 'provider', AccessRole::OfficeManager],
            'admin who is Office Manager' => [['partner_role' => 'Office Manager', 'partner_is_admin' => true], 'provider', AccessRole::CompanyAdmin],
            'invited as Office Manager' => [['partner_role' => null], 'office_manager', AccessRole::OfficeManager],
            'provider' => [['partner_role' => 'Provider'], 'office_manager', null],
        ];
    }

    /** @param  array<string, mixed>  $claims */
    #[DataProvider('newMembers')]
    public function test_joining_asks_for_the_role_the_job_calls_for(array $claims, string $invitedAs, ?AccessRole $expected): void
    {
        $marketplace = new FakeMarketplace;
        $marketplace->practices['talkehr/1011163'] = FakeMarketplace::practiceExample();
        Invitation::factory()->for($this->company)->for(TrainingRole::query()->where('key', $invitedAs)->sole())->create(['external_user_id' => '53']);
        session([MarketplaceSignInController::PENDING_IDENTITY => $claims + FakeMarketplace::claims(), MarketplaceSignInController::PENDING_SINCE => now()->getTimestamp()]);

        Livewire::test('pages::onboarding')->call('confirm')->assertRedirect(route('dashboard'));

        $member = CompanyMember::query()->latest('id')->first();
        $this->assertSame([], $this->roles($member));
        $this->assertSame($expected, RoleRequest::query()->where('company_member_id', $member->id)->first()?->role);
        Notification::assertSentTimes(RoleRequestWaiting::class, $expected === null ? 0 : 1);
    }
}
