<?php

namespace Tests\Feature;

use App\Modules\Companies\Actions\DecideJoinRequest;
use App\Modules\Companies\Actions\InviteMember;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Http\InvitationController;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Companies\Models\JoinRequest;
use App\Modules\Companies\Notifications\InvitationToJoin;
use App\Modules\Companies\Notifications\SomeoneAsksToJoin;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Integrations\Marketplace\Actions\ProvisionMember;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningRefusal;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Models\TrainingRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private FakeMarketplace $marketplace;

    private Company $company;

    private CompanyMember $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Sleep::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->marketplace = new FakeMarketplace;
        $this->marketplace->practices['talkehr/1011163'] = FakeMarketplace::practiceExample();
        $this->company = Company::factory()->create(['name' => 'Example Clinic', 'external_practice_id' => '1011163']);
        $this->manager = $this->member($this->company, AccessRole::CompanyManager);
    }

    private function invite(string $email = 'jane@practice.test'): Invitation
    {
        return app(InviteMember::class)->handle($this->company, 'Jane Provider', $email, TrainingRoleKey::OfficeManager, $this->manager->user);
    }

    /** The link in the latest email to this address. */
    private function link(string $email = 'jane@practice.test'): string
    {
        $link = null;
        Notification::assertSentOnDemand(InvitationToJoin::class, function (InvitationToJoin $mail, array $channels, AnonymousNotifiable $to) use ($email, &$link): bool {
            if ($to->routes['mail'] === $email) {
                $link = $mail->url();
            }

            return true;
        });

        return $link ?? $this->fail("No invitation was sent to {$email}.");
    }

    /** @param  array<string, mixed>  $claims */
    private function signIn(array $claims = ['partner_role' => null]): Testable
    {
        $url = $this->get(route('login'))->headers->get('Location');
        $this->get(route('auth.marketplace.callback', $this->marketplace->approve($url, $claims)))->assertRedirect(route('onboarding'));

        return Livewire::test('pages::onboarding');
    }

    /** @param  array<string, mixed>  $claims */
    private function uninvited(array $claims = []): Testable
    {
        session([MarketplaceSignInController::PENDING_IDENTITY => $claims + FakeMarketplace::claims(), MarketplaceSignInController::PENDING_SINCE => now()->getTimestamp()]);

        return Livewire::test('pages::onboarding')->call('confirm')->assertSee(ProvisioningRefusal::InvitationNeeded->message());
    }

    private function managing(): Testable
    {
        return Livewire::actingAs($this->manager->user)->test('pages::company.invitations');
    }

    public function test_a_manager_invites_someone_who_joins_through_the_link(): void
    {
        $this->managing()
            ->set(['name' => 'Jane Provider', 'email' => ' Jane@Practice.test', 'role' => 'office_manager'])
            ->call('invite')->assertHasNoErrors()->assertSee('jane@practice.test');
        $this->assertDatabaseCount('users', 1);
        auth()->logout();

        $this->get($this->link())->assertOk()->assertSee('Join Example Clinic');
        $this->signIn()->assertSee('Office Manager')->call('confirm')->assertRedirect(route('dashboard'));

        $member = CompanyMember::query()->with('trainingRole')->latest('id')->first();
        $this->assertAuthenticatedAs($member->user);
        $this->assertSame([$this->company->id, 'office_manager', TrainingRoleSource::Manager], [$member->company_id, $member->trainingRole->key, $member->role_source]);
        $invitation = Invitation::query()->sole();
        $this->assertSame([InvitationStatus::Accepted, $member->user_id], [$invitation->status, $invitation->accepted_by_user_id]);
        $this->assertNull(session(InvitationController::OPENED));
        $this->get($this->link())->assertNotFound()->assertSee('no longer works');
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.sent', 'actor_id' => $this->manager->user_id, 'company_id' => $this->company->id]);
    }

    public function test_the_partner_role_goes_before_the_invited_role(): void
    {
        $this->invite();
        $this->get($this->link());

        $this->signIn([])->call('confirm')->assertRedirect(route('dashboard'));

        $member = CompanyMember::query()->with('trainingRole')->latest('id')->first();
        $this->assertSame(['np', TrainingRoleSource::Partner], [$member->trainingRole->key, $member->role_source]);
    }

    public function test_only_a_hash_of_the_link_is_stored_and_the_queued_email_is_encrypted(): void
    {
        $invitation = $this->invite();
        $token = basename($this->link());

        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertTrue(is_subclass_of(InvitationToJoin::class, ShouldBeEncrypted::class));
        $this->assertStringNotContainsString($token, json_encode([$this->app['db']->table('invitations')->get(), $this->app['db']->table('audit_logs')->get()]));
    }

    public function test_the_invitation_works_only_for_its_own_practice(): void
    {
        $this->invite();
        $this->get($this->link());
        $other = Company::factory()->create(['external_practice_id' => '2022']);
        $this->member($other);
        $practice = FakeMarketplace::practiceExample();
        $practice['practice']['id'] = '2022';
        $this->marketplace->practices['talkehr/2022'] = $practice;

        $this->signIn(['practice' => ['id' => '2022'] + FakeMarketplace::claims()['practice']])
            ->assertSee('Your invitation is for another practice')
            ->call('confirm')->assertSee(ProvisioningRefusal::InvitationNeeded->message());

        $this->assertDatabaseCount('company_members', 2);
        $this->assertSame(InvitationStatus::Open, Invitation::query()->sole()->status);
    }

    public function test_an_invitation_of_another_practice_is_refused_even_when_it_reaches_the_setup(): void
    {
        $foreign = Invitation::factory()->create();

        $this->assertUnusable($foreign);
    }

    public function test_an_invitation_made_for_someone_else_is_refused_even_when_it_reaches_the_setup(): void
    {
        $this->assertUnusable(Invitation::factory()->for($this->company)->create(['external_user_id' => 'someone-else']));
    }

    private function assertUnusable(Invitation $invitation): void
    {
        $request = (new ProvisioningRequest)->forceFill([
            'external_user_id' => '53', 'partner' => 'talkehr', 'external_practice_id' => '1011163', 'claims' => FakeMarketplace::claims(),
            'training_role_id' => TrainingRole::query()->first()->id, 'role_source' => TrainingRoleSource::User,
            'status' => ProvisioningStatus::Pending, 'invitation_id' => $invitation->id,
        ]);
        $request->save();

        app(ProvisionMember::class)->handle($request);

        $this->assertSame(ProvisioningRefusal::InvitationUnusable, $request->fresh()->refusal);
        $this->assertSame(InvitationStatus::Open, $invitation->fresh()->status);
        $this->assertDatabaseCount('company_members', 1);
    }

    public function test_an_old_link_does_not_work(): void
    {
        $this->invite();
        $link = $this->link();
        $this->travelTo(now()->addDays(14)->subMinutes(10));
        $this->get($link)->assertOk();
        $page = $this->signIn(['partner_role' => null, 'iat' => time(), 'exp' => now()->addMinutes(5)->timestamp]);

        $this->travel(20)->minutes();

        $page->call('$refresh')->assertSee('Choose your role')
            ->set('role', 'provider')->call('confirm')->assertSee(ProvisioningRefusal::InvitationNeeded->message());
        $this->get($link)->assertNotFound();
        $this->assertDatabaseCount('company_members', 1);
    }

    public function test_an_invitation_confirmed_in_time_survives_an_outage(): void
    {
        $this->invite();
        $this->get($this->link());
        $page = $this->signIn();
        Invitation::query()->update(['expires_at' => now()->addMinute()]);
        $this->marketplace->apiFailures = ['down', 'down'];
        $page->call('confirm')->assertSee('We are finishing your setup');

        $this->travel(6)->minutes();
        app(ProvisionMember::class)->handle(ProvisioningRequest::query()->sole());

        $this->assertSame(ProvisioningStatus::Completed, ProvisioningRequest::query()->sole()->status);
    }

    public function test_cancelling_beats_a_page_that_was_already_open(): void
    {
        $invitation = $this->invite();
        $this->get($this->link());
        $this->signIn();
        $this->marketplace->apiFailures = ['down', 'down'];
        Livewire::test('pages::onboarding')->call('confirm');

        app(InviteMember::class)->cancel($invitation, $this->manager->user);
        app(ProvisionMember::class)->handle(ProvisioningRequest::query()->sole());

        $this->assertSame(ProvisioningRefusal::InvitationUnusable, ProvisioningRequest::query()->sole()->refusal);
        $this->assertDatabaseCount('company_members', 1);
        Livewire::test('pages::onboarding')->assertSee('Ask to join');
    }

    public function test_sending_again_replaces_the_link_and_is_not_possible_at_once(): void
    {
        $invitation = $this->invite();
        $old = $this->link();
        $this->managing()->call('resend', $invitation->id)->assertHasErrors('invitation')->assertSee('less than 5 minutes ago')
            ->call('cancel', $this->invite('other@practice.test')->id)->assertHasNoErrors();

        $this->travel(20)->days();
        $this->managing()->assertSee('Expired')->call('resend', $invitation->id)->assertHasNoErrors();

        $this->assertNotSame($old, $this->link());
        $this->get($old)->assertNotFound();
        $this->get($this->link())->assertOk();
    }

    public function test_the_same_person_is_not_invited_twice(): void
    {
        $this->invite();
        $fields = ['name' => 'Jane', 'role' => 'np'];

        $this->managing()->set($fields + ['email' => 'JANE@practice.test'])->call('invite')->assertHasErrors('email');
        $this->managing()->set($fields + ['email' => $this->manager->user->email])->call('invite')->assertHasErrors('email');
        $this->assertDatabaseCount('invitations', 1);

        app(InviteMember::class)->cancel(Invitation::query()->sole(), $this->manager->user);
        $this->managing()->set($fields + ['email' => 'jane@practice.test'])->call('invite')->assertHasNoErrors();
    }

    public function test_a_manager_cannot_invite_with_the_admin_role(): void
    {
        $this->managing()->set(['name' => 'Jane', 'email' => 'jane@practice.test', 'role' => 'admin'])->call('invite')->assertHasErrors('role');

        $this->assertDatabaseEmpty('invitations');
    }

    public function test_a_practice_name_cannot_put_a_link_into_the_email(): void
    {
        $this->company->update(['name' => '[Click](https://evil.test) <b>x</b>']);

        $html = (string) InvitationToJoin::for($this->invite()->load('company'), 'token')->toMail(new AnonymousNotifiable)->render();

        $this->assertStringNotContainsString('href="https://evil.test', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    public function test_an_uninvited_colleague_asks_and_joins_after_approval(): void
    {
        $learner = $this->member($this->company);
        $page = $this->uninvited()->call('askToJoin')->assertSee('You asked to join')->assertDontSee('Try again');
        Notification::assertSentTo($this->manager->user, SomeoneAsksToJoin::class);
        Notification::assertNotSentTo($learner->user, SomeoneAsksToJoin::class);
        $this->assertDatabaseCount('company_members', 2);

        $request = JoinRequest::query()->sole();
        app(DecideJoinRequest::class)->approve($request, $this->manager->user);

        $this->assertSame('53', Invitation::query()->sole()->external_user_id);
        $this->link();
        $page->call('$refresh')->assertSee('Confirm and continue')->call('confirm')->assertRedirect(route('dashboard'));
        $this->assertDatabaseCount('company_members', 3);
    }

    public function test_an_approval_does_not_let_someone_else_in(): void
    {
        $this->uninvited()->call('askToJoin');
        app(DecideJoinRequest::class)->approve(JoinRequest::query()->sole(), $this->manager->user);

        $this->get($this->link())->assertOk();
        $this->signIn(['sub' => '54'])->set('role', 'provider')->call('confirm')->assertSee(ProvisioningRefusal::InvitationNeeded->message());

        $this->assertDatabaseCount('company_members', 1);
    }

    public function test_approval_takes_over_an_invitation_already_on_its_way(): void
    {
        $this->invite();
        $this->uninvited()->call('askToJoin');

        $this->managing()->call('approve', JoinRequest::query()->sole()->id)->assertHasNoErrors();

        $this->assertSame('53', Invitation::query()->sole()->external_user_id);
    }

    public function test_two_people_with_one_email_do_not_take_each_others_approval(): void
    {
        $this->uninvited()->call('askToJoin');
        $this->uninvited(['sub' => '54'])->call('askToJoin');
        [$first, $second] = JoinRequest::query()->orderBy('id')->pluck('id');

        $this->managing()->call('approve', $first)->assertHasNoErrors()->call('approve', $second)->assertHasErrors('request');

        $this->assertSame('53', Invitation::query()->sole()->external_user_id);
        $this->assertSame(JoinRequestStatus::Open, JoinRequest::query()->find($second)->status);
    }

    public function test_a_declined_person_cannot_ask_again_but_can_be_invited(): void
    {
        $page = $this->uninvited()->call('askToJoin');
        $this->managing()->call('decline', JoinRequest::query()->sole()->id);
        auth()->logout();

        $page->call('$refresh')->assertSee('Your request was declined')->assertDontSee('Ask to join')->call('askToJoin')->assertForbidden();
        Notification::assertSentTimes(SomeoneAsksToJoin::class, 1);

        $this->invite();
        $this->get($this->link());
        $this->signIn([])->assertDontSee('declined')->call('confirm')->assertRedirect(route('dashboard'));
    }

    public function test_nobody_can_ask_before_being_refused(): void
    {
        session([MarketplaceSignInController::PENDING_IDENTITY => FakeMarketplace::claims(), MarketplaceSignInController::PENDING_SINCE => now()->getTimestamp()]);

        Livewire::test('pages::onboarding')->call('askToJoin')->assertForbidden();
        $this->assertDatabaseEmpty('join_requests');
    }

    public function test_joining_by_invitation_closes_the_open_request(): void
    {
        $this->uninvited()->call('askToJoin');
        $this->invite();
        $this->get($this->link());

        $this->signIn([])->call('confirm')->assertRedirect(route('dashboard'));

        $this->assertSame(JoinRequestStatus::Approved, JoinRequest::query()->sole()->status);
    }

    public function test_empower_decides_for_a_practice_without_an_active_manager(): void
    {
        $this->manager->forceFill(['membership_status' => MembershipStatus::Suspended])->save();
        $admin = $this->platformAdmin();

        $this->uninvited()->call('askToJoin');

        Notification::assertNotSentTo($this->manager->user, SomeoneAsksToJoin::class);
        Notification::assertSentTo($admin, SomeoneAsksToJoin::class);
        Livewire::actingAs($admin)->test('pages::platform.setups')->assertSee('Example Clinic')->call('approve', JoinRequest::query()->sole()->id)->assertHasNoErrors();
        $this->assertSame($admin->id, Invitation::query()->sole()->invited_by);
    }

    public function test_someone_who_does_not_manage_the_practice_cannot_decide(): void
    {
        $request = JoinRequest::factory()->for($this->company)->create();
        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin);

        $this->expectException(AuthorizationException::class);
        app(DecideJoinRequest::class)->approve($request, $stranger->user);
    }
}
