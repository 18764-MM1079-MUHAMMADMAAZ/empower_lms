<?php

namespace Tests\Feature;

use App\Modules\Identity\Http\MarketplaceSignInController;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class MarketplaceSignInTest extends TestCase
{
    use RefreshDatabase;

    private FakeMarketplace $marketplace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->marketplace = new FakeMarketplace;
    }

    private function start(): string
    {
        return $this->get(route('login'))->assertRedirect()->headers->get('Location');
    }

    /** @param  array<string, mixed>  $claims */
    private function signIn(array $claims = [], ?string $token = null): TestResponse
    {
        return $this->get(route('auth.marketplace.callback', $this->marketplace->approve($this->start(), $claims, $token)));
    }

    private function assertRefused(TestResponse $response, int $status = 403): void
    {
        $response->assertStatus($status)->assertSee('We could not sign you in');
        $this->assertFalse(session()->has(MarketplaceSignInController::PENDING_IDENTITY));
    }

    public function test_sign_in_asks_the_marketplace_with_state_nonce_and_pkce(): void
    {
        $url = $this->start();
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith(FakeMarketplace::URL.'/oauth/authorize?', $url);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(route('auth.marketplace.callback'), $query['redirect_uri']);
        $this->assertSame(43, strlen($query['code_challenge']));
        $this->assertSame([40, 40], [strlen($query['state']), strlen($query['nonce'])]);
        $this->assertStringNotContainsString(FakeMarketplace::CLIENT_SECRET, $url);
    }

    public function test_a_verified_person_is_welcomed_with_their_practice(): void
    {
        $before = $this->startedSessionId();

        $this->signIn()->assertRedirect(route('onboarding'));

        $this->assertNotSame($before, session()->getId());
        $this->assertSame(FakeMarketplace::claims(), session(MarketplaceSignInController::PENDING_IDENTITY));
        $this->get(route('onboarding'))->assertOk()->assertSee('Jane Provider')->assertSee('Example Clinic');
        $this->assertGuest();
    }

    private function startedSessionId(): string
    {
        $this->start();

        return session()->getId();
    }

    public function test_empower_staff_need_no_practice(): void
    {
        $this->signIn(FakeMarketplace::claims('staff'))->assertRedirect(route('onboarding'));

        $this->get(route('onboarding'))->assertOk()->assertSee('Sam Staff');
    }

    public function test_the_welcome_page_needs_a_sign_in(): void
    {
        $this->get(route('onboarding'))->assertRedirect(route('home'));
    }

    public function test_a_callback_works_once(): void
    {
        $query = $this->marketplace->approve($this->start());

        $this->get(route('auth.marketplace.callback', $query))->assertRedirect(route('onboarding'));
        $this->get(route('auth.marketplace.callback', $query))->assertForbidden();
    }

    public function test_a_callback_from_another_browser_is_refused(): void
    {
        $query = $this->marketplace->approve($this->start());
        $this->flushSession();

        $this->assertRefused($this->get(route('auth.marketplace.callback', $query)));
        Http::assertNothingSent();
    }

    public function test_a_sign_in_left_open_for_too_long_is_refused(): void
    {
        $query = $this->marketplace->approve($this->start());
        $this->travel(11)->minutes();

        $this->assertRefused($this->get(route('auth.marketplace.callback', $query)));
    }

    public function test_sign_ins_in_two_tabs_do_not_break_each_other(): void
    {
        $first = $this->start();
        $this->start();

        $this->get(route('auth.marketplace.callback', $this->marketplace->approve($first)))->assertRedirect(route('onboarding'));
    }

    public function test_a_code_from_another_sign_in_is_refused(): void
    {
        $stolen = $this->marketplace->approve($this->start());
        $own = $this->marketplace->approve($this->start());

        $this->assertRefused($this->get(route('auth.marketplace.callback', ['code' => $stolen['code'], 'state' => $own['state']])));
    }

    public function test_a_refusal_by_the_marketplace_is_explained(): void
    {
        parse_str(parse_url($this->start(), PHP_URL_QUERY), $query);

        $response = $this->get(route('auth.marketplace.callback', ['error' => 'access_denied', 'state' => $query['state']]));

        $this->assertRefused($response);
        $response->assertSee('did not allow this sign-in');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badClaims(): array
    {
        return [
            'another issuer' => [['iss' => 'https://evil.test']],
            'another audience' => [['aud' => 'moodle']],
            'several audiences' => [['aud' => [FakeMarketplace::CLIENT_ID, 'moodle']]],
            'another nonce' => [['nonce' => 'replayed']],
            'no nonce' => [['nonce' => null]],
            'expired' => [['exp' => time() - 120]],
            'no expiry' => [['exp' => null]],
            'issued in the future' => [['iat' => time() + 600]],
            'no subject' => [['sub' => null]],
            'no user type' => [['empower_user_type' => null]],
            'unknown user type' => [['empower_user_type' => 'admin']],
            'client without a practice' => [['practice' => null]],
            'unknown partner' => [['practice' => ['partner' => 'other', 'id' => '1', 'name' => 'Clinic']]],
            'practice without an id' => [['practice' => ['partner' => 'talkehr', 'name' => 'Clinic']]],
            'invalid email' => [['email' => 'not-an-email']],
        ];
    }

    /** @param  array<string, mixed>  $claims */
    #[DataProvider('badClaims')]
    public function test_a_token_with_wrong_claims_is_refused(array $claims): void
    {
        $this->assertRefused($this->signIn($claims));
    }

    public function test_a_small_clock_difference_is_accepted(): void
    {
        $this->signIn(['iat' => time() + 30, 'exp' => time() - 30])->assertRedirect(route('onboarding'));
    }

    public function test_a_token_signed_with_an_unpublished_key_is_refused(): void
    {
        $this->marketplace->signingKey = 'key-2';

        $this->assertRefused($this->signIn());
    }

    public function test_a_token_signed_by_someone_else_under_a_known_key_id_is_refused(): void
    {
        $this->assertForgeryRefused(fn (array $payload): string => JWT::encode($payload, FakeMarketplace::key('attacker')['private'], 'RS256', 'key-1'));
    }

    public function test_a_token_that_picks_its_own_algorithm_is_refused(): void
    {
        $this->assertForgeryRefused(fn (array $payload): string => JWT::encode($payload, str_repeat(FakeMarketplace::key('key-1')['jwk']['n'], 2), 'HS256', 'key-1'));

        $encode = fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');
        $this->assertForgeryRefused(fn (array $payload): string => $encode(['alg' => 'none', 'kid' => 'key-1']).'.'.$encode($payload).'.');
    }

    /** @param  callable(array<string, mixed>): string  $forge  gets claims that are all correct */
    private function assertForgeryRefused(callable $forge): void
    {
        $url = $this->start();
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $payload = FakeMarketplace::claims() + ['iss' => FakeMarketplace::URL, 'aud' => FakeMarketplace::CLIENT_ID, 'iat' => time(), 'exp' => time() + 300, 'nonce' => $query['nonce']];

        $this->assertRefused($this->get(route('auth.marketplace.callback', $this->marketplace->approve($url, token: $forge($payload)))));
    }

    public function test_a_new_marketplace_key_is_picked_up_once_a_minute_at_most(): void
    {
        $this->signIn()->assertRedirect(route('onboarding'));
        $this->assertSame(1, $this->marketplace->keyDownloads);

        $this->marketplace->signingKey = 'key-2';
        $this->marketplace->publishedKeys = ['key-1', 'key-2'];
        $this->signIn()->assertRedirect(route('onboarding'));
        $this->assertSame(2, $this->marketplace->keyDownloads);

        $this->marketplace->signingKey = 'made-up';
        $this->signIn()->assertForbidden();
        $this->assertSame(2, $this->marketplace->keyDownloads);
    }

    public function test_an_unreachable_marketplace_gives_a_clear_message(): void
    {
        $query = $this->marketplace->approve($this->start());
        Http::swap(new Factory);
        Http::fake(fn () => Http::failedConnection());

        $response = $this->get(route('auth.marketplace.callback', $query));

        $this->assertRefused($response, 503);
        $response->assertSee('not responding');
    }

    public function test_failures_are_logged_without_tokens_codes_or_personal_data(): void
    {
        Log::spy();
        $query = $this->marketplace->approve($this->start(), ['aud' => 'moodle']);

        $this->get(route('auth.marketplace.callback', $query))->assertForbidden();

        Log::shouldHaveReceived('warning')->once()->with('Marketplace sign-in failed.', ['reason' => 'invalid_token', 'detail' => 'audience']);
    }

    public function test_sign_in_is_off_until_it_is_configured(): void
    {
        config(['marketplace.oidc.client_secret' => null]);

        $this->get(route('home'))->assertOk()->assertDontSee('Sign in with Empower Marketplace');
        $this->get(route('login'))->assertServiceUnavailable()->assertDontSee('Try again');
    }

    public function test_the_start_page_offers_sign_in_once_configured(): void
    {
        $this->get(route('home'))->assertSee('Sign in with Empower Marketplace')->assertSee(route('login'));
    }

    public function test_signing_out_ends_the_lms_session_and_offers_the_marketplace_sign_out(): void
    {
        $this->signIn();

        $this->post(route('logout'))->assertRedirect(route('signed-out'));

        $this->assertFalse(session()->has(MarketplaceSignInController::PENDING_IDENTITY));
        $this->get(route('signed-out'))->assertOk()->assertSee(FakeMarketplace::URL.'/oidc/logout?');
        $this->get(route('onboarding'))->assertRedirect(route('home'));
    }

    public function test_signing_out_needs_a_form_not_a_link(): void
    {
        $this->get('/logout')->assertMethodNotAllowed();
    }
}
