<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Identity\Models\ExternalIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class IdentityTest extends TestCase
{
    use RefreshDatabase;

    private FakeMarketplace $marketplace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->marketplace = new FakeMarketplace;
    }

    /** @param  array<string, mixed>  $claims */
    private function signIn(array $claims = []): TestResponse
    {
        $url = $this->get(route('login'))->headers->get('Location');

        return $this->get(route('auth.marketplace.callback', $this->marketplace->approve($url, $claims)));
    }

    private function knownUser(): User
    {
        $user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@practice.test']);
        ExternalIdentity::factory()->for($user)->create(['external_user_id' => '53', 'external_email' => 'old@practice.test']);
        CompanyMember::factory()->for($user)->for(Company::factory()->create(['external_practice_id' => '1011163']))->create();

        return $user;
    }

    public function test_a_known_person_keeps_their_user_when_their_email_changed(): void
    {
        $user = $this->knownUser();

        $this->signIn()->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'jane@practice.test', 'name' => 'Jane Provider']);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.profile_changed', 'subject_id' => $user->id]);
    }

    public function test_the_same_email_never_links_to_an_existing_user(): void
    {
        $other = User::factory()->create(['email' => 'jane@practice.test']);
        ExternalIdentity::factory()->for($other)->create(['external_user_id' => '99']);

        $this->signIn()->assertRedirect(route('onboarding'));

        $this->assertGuest();
        $this->assertTrue(session()->has(MarketplaceSignInController::PENDING_IDENTITY));
    }

    public function test_a_blocked_user_is_not_signed_in(): void
    {
        $user = User::factory()->blocked()->create();
        ExternalIdentity::factory()->for($user)->create(['external_user_id' => '53']);

        $this->signIn()->assertForbidden()->assertSee('turned off');

        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_a_signed_in_user_can_sign_out(): void
    {
        $user = $this->knownUser();
        $this->signIn();
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect(route('signed-out'));

        $this->assertGuest();
    }

    public function test_signing_in_as_someone_else_replaces_the_earlier_user(): void
    {
        $user = $this->knownUser();
        $this->signIn();
        $this->assertAuthenticatedAs($user);

        $this->signIn(['sub' => '54'])->assertRedirect(route('onboarding'));

        $this->assertGuest();
    }

    public function test_no_password_is_stored(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'password'));
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
    }
}
