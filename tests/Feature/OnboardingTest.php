<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Identity\Actions\RecordMarketplaceSignIn;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Actions\ApplyUserState;
use App\Modules\Integrations\Marketplace\Actions\ProvisionMember;
use App\Modules\Integrations\Marketplace\Actions\StartProvisioning;
use App\Modules\Integrations\Marketplace\Data\UserRecord;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningRefusal;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Jobs\FinishProvisioning;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Integrations\Marketplace\Notifications\ProvisioningNeedsAttention;
use App\Modules\Roles\Models\TrainingRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private FakeMarketplace $marketplace;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Sleep::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->marketplace = new FakeMarketplace;
        $this->marketplace->practices['talkehr/1011163'] = FakeMarketplace::practiceExample();
    }

    /** @param  array<string, mixed>  $claims */
    private function verified(array $claims = []): Testable
    {
        session([MarketplaceSignInController::PENDING_IDENTITY => $claims + FakeMarketplace::claims(), MarketplaceSignInController::PENDING_SINCE => now()->getTimestamp()]);

        return Livewire::test('pages::onboarding');
    }

    private function assertRefused(Testable $page, ProvisioningRefusal $refusal): void
    {
        $page->assertNoRedirect()->assertSee($refusal->message());
        $this->assertGuest();
        $this->assertNull(ProvisioningRequest::query()->latest('id')->first()->claims);
        Queue::assertNothingPushed();
    }

    public function test_the_rules_give_a_new_person_their_courses(): void
    {
        $np = TrainingRole::query()->where('key', 'np')->sole();
        $rule = CourseAssignmentRule::factory()->create(['training_role_id' => $np->id, 'state_code' => 'TX', 'partner' => 'talkehr']);
        CourseAssignmentRule::factory()->create(['state_code' => 'NY']);

        $this->verified()->call('confirm')->assertRedirect(route('dashboard'));

        $enrollment = Enrollment::query()->with('member.user')->sole();
        $this->assertSame([$rule->id, $rule->course_id, 'rule', null], [$enrollment->assignment_rule_id, $enrollment->course_id, $enrollment->assignment_source->value, $enrollment->assigned_by]);
        Notification::assertSentToTimes($enrollment->member->user, EnrolledInCourses::class, 1);
    }

    public function test_the_first_person_of_a_practice_joins_from_sign_in_to_dashboard(): void
    {
        $url = $this->get(route('login'))->headers->get('Location');
        $this->get(route('auth.marketplace.callback', $this->marketplace->approve($url)))->assertRedirect(route('onboarding'));
        $this->get(route('onboarding'))->assertOk()->assertSeeInOrder(['Jane Provider', 'Example Clinic', 'NP']);
        $this->assertDatabaseEmpty('users');

        Livewire::test('pages::onboarding')->call('confirm')->assertRedirect(route('dashboard'));

        $member = CompanyMember::query()->with(['user.externalIdentities', 'company', 'trainingRole'])->sole();
        $this->assertAuthenticatedAs($member->user);
        $this->assertSame(['jane@practice.test', '53'], [$member->user->email, $member->user->externalIdentities->sole()->external_user_id]);
        $this->assertSame(['Example Clinic', 'talkehr', '1011163', 'TX'], [$member->company->name, $member->company->partner->value, $member->company->external_practice_id, $member->company->state_code]);
        $this->assertSame(['np', 'partner', 'N.P/P.A'], [$member->trainingRole->key, $member->role_source->value, $member->partner_role_raw]);
        $this->assertDatabaseHas('company_entitlements', ['company_id' => $member->company_id, 'external_entitlement_id' => 'order:8812']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.joined', 'subject_id' => $member->id]);
        $this->assertFalse(session()->has(MarketplaceSignInController::PENDING_IDENTITY));
        $this->get(route('dashboard'))->assertOk()->assertSee('No courses yet');
    }

    public function test_the_page_needs_a_verified_person(): void
    {
        $this->get(route('onboarding'))->assertRedirect(route('home'));
        $this->verified()->tap(fn () => session()->flush())->call('confirm')->assertForbidden();
        $this->assertDatabaseEmpty('provisioning_requests');
    }

    public function test_staff_are_told_how_to_get_access(): void
    {
        $page = $this->verified(FakeMarketplace::claims('staff'))->assertSee('platform admin')->assertSee('7');

        $page->call('confirm')->assertForbidden();
    }

    /** @return array<string, array{string|null, bool|null, string|null}> */
    public static function partnerRoles(): array
    {
        return [
            'provider' => ['Provider', null, 'provider'],
            'other staff' => ['OTHER STAFF', null, 'provider'],
            'administrator' => ['Administrator', null, 'admin'],
            'first known of several' => ['Case Manager, Office Manager, Provider', null, 'office_manager'],
            'an admin keeps their own job' => ['Provider', true, 'provider'],
            'admin without a job' => [null, true, 'admin'],
            'unknown job' => ['Case Manager', false, null],
            'nothing sent' => [null, null, null],
        ];
    }

    #[DataProvider('partnerRoles')]
    public function test_the_partner_decides_the_role_when_it_can(?string $partnerRole, ?bool $isAdmin, ?string $expected): void
    {
        $page = $this->verified(['partner_role' => $partnerRole, 'partner_is_admin' => $isAdmin])->set('role', 'np')->call('confirm');

        $page->assertRedirect(route('dashboard'));
        $member = CompanyMember::query()->with('trainingRole')->sole();
        $this->assertSame([$expected ?? 'np', $expected === null ? 'user' : 'partner'], [$member->trainingRole->key, $member->role_source->value]);
    }

    public function test_nobody_can_choose_the_admin_role(): void
    {
        foreach (['admin', '', 'made-up'] as $role) {
            $this->verified(['partner_role' => null])->set('role', $role)->call('confirm')->assertHasErrors('role');
        }

        $this->assertDatabaseEmpty('provisioning_requests');
    }

    public function test_a_practice_without_an_active_package_gets_no_account(): void
    {
        foreach ([['status' => 'suspended'], ['ends_at' => '2020-01-01T00:00:00Z'], ['starts_at' => '2090-01-01T00:00:00Z']] as $change) {
            $practice = FakeMarketplace::practiceExample();
            $practice['entitlements'][0] = $change + $practice['entitlements'][0];
            $this->marketplace->practices['talkehr/1011163'] = $practice;

            $this->assertRefused($this->verified()->call('confirm'), ProvisioningRefusal::NoPackage);
        }

        foreach (['users', 'companies', 'company_members', 'company_entitlements', 'audit_logs'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }

    public function test_an_unknown_practice_gets_no_account(): void
    {
        $this->marketplace->practices = [];

        $this->assertRefused($this->verified()->call('confirm'), ProvisioningRefusal::UnknownPractice);
    }

    public function test_a_later_colleague_needs_an_invitation(): void
    {
        $this->member($this->company());

        $this->assertRefused($this->verified()->call('confirm'), ProvisioningRefusal::InvitationNeeded);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_suspended_practice_takes_nobody(): void
    {
        $this->company()->forceFill(['status' => CompanyStatus::Suspended])->save();

        $this->assertRefused($this->verified()->call('confirm'), ProvisioningRefusal::PracticeSuspended);
    }

    public function test_a_blocked_person_cannot_join_another_practice(): void
    {
        $this->knownUser()->forceFill(['status' => UserStatus::Blocked])->save();

        $this->assertRefused($this->verified()->call('confirm'), ProvisioningRefusal::UserBlocked);
        $this->assertDatabaseEmpty('companies');
    }

    private function company(): Company
    {
        return Company::factory()->create(['external_practice_id' => '1011163']);
    }

    private function knownUser(): User
    {
        $user = User::factory()->create();
        ExternalIdentity::factory()->for($user)->create(['external_user_id' => '53']);

        return $user;
    }

    public function test_the_same_email_does_not_take_over_an_existing_account(): void
    {
        $other = User::factory()->create(['email' => 'jane@practice.test']);

        $this->verified()->call('confirm')->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('users', 2);
        $this->assertNotSame($other->id, auth()->id());
    }

    public function test_a_known_person_can_join_a_second_practice(): void
    {
        $user = $this->knownUser();
        $this->member(Company::factory()->create(['name' => 'Earlier Clinic']), user: $user);

        $url = $this->get(route('login'))->headers->get('Location');
        $this->get(route('auth.marketplace.callback', $this->marketplace->approve($url)))->assertRedirect(route('onboarding'));
        $this->assertAuthenticatedAs($user);
        Livewire::test('pages::onboarding')->call('confirm')->assertRedirect(route('dashboard'));

        $this->assertSame(2, $user->memberships()->count());
        $this->get(route('dashboard'))->assertOk()->assertSee('Example Clinic');
    }

    public function test_signing_in_opens_the_practice_picked_at_the_marketplace(): void
    {
        $user = $this->knownUser();
        $this->member(Company::factory()->create(), user: $user);
        $this->member($this->company()->fill(['name' => 'Picked Clinic']), user: $user)->company->save();

        $url = $this->get(route('login'))->headers->get('Location');
        $this->get(route('auth.marketplace.callback', $this->marketplace->approve($url)))->assertRedirect(route('dashboard'));

        $this->assertSame(Company::query()->where('external_practice_id', '1011163')->sole()->id, session('company_id'));
    }

    public function test_an_outage_is_finished_in_the_background_and_lets_the_person_in(): void
    {
        $this->marketplace->apiFailures = ['down', 'down'];
        $page = $this->verified()->call('confirm')->assertNoRedirect()->assertSee('We are finishing your setup');
        $this->assertGuest();
        $request = ProvisioningRequest::query()->sole();
        $this->assertSame([ProvisioningStatus::Pending, 1, 'no_connection'], [$request->status, $request->attempts, $request->last_error]);
        Queue::assertPushedOn('integration', FinishProvisioning::class, fn (FinishProvisioning $job): bool => $job->delay->equalTo(now()->addMinute()) || abs($job->delay->diffInSeconds(now()->addMinute())) < 5);

        $page->call('confirm');
        Queue::assertPushed(FinishProvisioning::class, 1);
        $this->assertDatabaseCount('provisioning_requests', 1);

        app()->call([new FinishProvisioning($request->id), 'handle']);
        $page->call('enterWhenReady')->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertNull($request->fresh()->claims);
    }

    public function test_running_a_finished_request_again_changes_nothing(): void
    {
        $this->verified()->call('confirm');
        $request = ProvisioningRequest::query()->sole();

        app(ProvisionMember::class)->handle($request);

        $this->assertDatabaseCount('company_members', 1);
        $this->assertSame(1, $request->fresh()->attempts);
    }

    public function test_someone_else_cannot_enter_through_a_finished_request(): void
    {
        $this->marketplace->apiFailures = ['down', 'down'];
        $this->verified()->call('confirm');
        app()->call([new FinishProvisioning(ProvisioningRequest::query()->sole()->id), 'handle']);

        $this->verified(['sub' => '54'])->call('enterWhenReady')->assertNoRedirect();
        $this->assertGuest();
    }

    public function test_giving_up_tells_platform_admins_who_can_try_again(): void
    {
        $admin = $this->platformAdmin();
        $this->platformAdmin(isStaff: false);
        $this->marketplace->apiFailures = ['down', 'down'];
        $page = $this->verified()->call('confirm');
        $request = ProvisioningRequest::query()->sole();

        (new FinishProvisioning($request->id))->failed(null);

        $this->assertSame(ProvisioningStatus::Failed, $request->fresh()->status);
        Notification::assertSentTimes(ProvisioningNeedsAttention::class, 1);
        Notification::assertSentTo($admin, ProvisioningNeedsAttention::class);
        $page->call('$refresh')->assertSee('We could not finish your setup');

        $this->actingAs($admin)->get(route('platform.setups'))->assertOk()->assertSee('jane@practice.test')->assertSee('no connection');
        Livewire::test('pages::platform.setups')->call('retry', $request->id);
        $this->assertSame(ProvisioningStatus::Pending, $request->fresh()->status);
        Queue::assertPushed(FinishProvisioning::class, 2);
    }

    public function test_wrong_credentials_are_not_retried_for_an_hour(): void
    {
        config(['marketplace.api.client_secret' => 'wrong']);

        $this->verified()->call('confirm')->assertSee('We could not finish your setup');

        Queue::assertNothingPushed();
        $this->assertSame('not_authorized', ProvisioningRequest::query()->sole()->last_error);
    }

    public function test_after_a_failure_the_person_can_try_again_themselves(): void
    {
        config(['marketplace.api.client_secret' => 'wrong']);
        $page = $this->verified()->call('confirm')->assertSee('Try again');

        config(['marketplace.api.client_secret' => FakeMarketplace::API_CLIENT_SECRET]);
        $page->call('confirm')->assertRedirect(route('dashboard'));

        $this->assertSame(2, ProvisioningRequest::query()->where('status', ProvisioningStatus::Completed)->whereNull('claims')->count());
    }

    public function test_only_platform_admins_see_and_retry_setups(): void
    {
        $member = $this->member(Company::factory()->create());

        $this->actingAs($member->user)->get(route('platform.setups'))->assertNotFound();
        Livewire::test('pages::platform.setups')->assertNotFound();

        $this->expectException(AuthorizationException::class);
        app(StartProvisioning::class)->retry(new ProvisioningRequest, $member->user);
    }

    public function test_confirming_again_and_again_is_limited(): void
    {
        $this->marketplace->practices = [];
        $page = $this->verified();

        foreach (range(1, 7) as $ignored) {
            $page->call('confirm');
        }

        $page->assertSee('Please wait a minute');
        $this->assertDatabaseCount('provisioning_requests', 5);
    }

    public function test_someone_switched_off_at_the_marketplace_cannot_join_another_practice(): void
    {
        $user = $this->knownUser();
        app(ApplyUserState::class)->handle(new UserRecord('53', false, true, 5));

        $this->assertRefused($this->verified()->call('confirm'), ProvisioningRefusal::UserBlocked);
        $this->assertDatabaseEmpty('company_members');

        // Only a new sign-in proves that the account is on again.
        app(RecordMarketplaceSignIn::class)->handle(MarketplaceIdentity::fromClaims(FakeMarketplace::claims()));
        $this->verified()->call('confirm')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_sign_in_that_is_not_finished_in_time_has_to_be_repeated(): void
    {
        $page = $this->verified();
        $this->travel(31)->minutes();

        $page->call('enterWhenReady')->assertRedirect(route('home'));
        $page->call('confirm')->assertForbidden();
        Livewire::test('pages::onboarding')->assertRedirect(route('home'));
        $this->assertDatabaseEmpty('provisioning_requests');
    }
}
