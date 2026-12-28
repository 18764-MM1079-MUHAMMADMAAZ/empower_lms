<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\SignInFailure;
use App\Modules\Identity\Exceptions\SignInFailed;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** OpenID Connect sign-in at the Marketplace: authorization code flow with PKCE. */
class MarketplaceSignIn
{
    private const SESSION_KEY = 'marketplace_sign_in';

    private const VALID_SECONDS = 600;

    /** Sign-ins one browser can have open at once, for example in several tabs. */
    private const MAX_OPEN = 5;

    public function __construct(private readonly IdTokenVerifier $tokens) {}

    public static function isConfigured(): bool
    {
        $oidc = config('marketplace.oidc');

        return filled($oidc['issuer']) && filled($oidc['client_id']) && filled($oidc['client_secret']);
    }

    /**
     * Remembers a new sign-in in the session and returns the Marketplace address to go to.
     *
     * @throws SignInFailed
     */
    public function start(Session $session): string
    {
        $this->ensureConfigured();

        $state = Str::random(40);
        $attempt = ['nonce' => Str::random(40), 'verifier' => Str::random(64), 'started_at' => now()->getTimestamp()];

        $open = $session->get(self::SESSION_KEY, []);
        $session->put(self::SESSION_KEY, array_slice($open, -(self::MAX_OPEN - 1), preserve_keys: true) + [$state => $attempt]);

        return config('marketplace.oidc.authorize_url').'?'.http_build_query([
            'client_id' => config('marketplace.oidc.client_id'),
            'redirect_uri' => route('auth.marketplace.callback'),
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'state' => $state,
            'nonce' => $attempt['nonce'],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $attempt['verifier'], true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Finishes the sign-in that the state belongs to. Each state works once.
     *
     * @throws SignInFailed
     */
    public function finish(Session $session, string $state, ?string $code): MarketplaceIdentity
    {
        $this->ensureConfigured();

        $open = $session->get(self::SESSION_KEY, []);
        $attempt = $open[$state] ?? null;
        unset($open[$state]);
        $session->put(self::SESSION_KEY, $open);

        if ($attempt === null || now()->getTimestamp() - $attempt['started_at'] > self::VALID_SECONDS) {
            throw new SignInFailed(SignInFailure::StateMismatch);
        }

        if (blank($code)) {
            throw new SignInFailed(SignInFailure::Refused);
        }

        return MarketplaceIdentity::fromClaims($this->tokens->verify($this->exchange($code, $attempt['verifier']), $attempt['nonce']));
    }

    /**
     * Swaps the code for the ID token. The other tokens in the reply are not needed or kept.
     *
     * @throws SignInFailed
     */
    private function exchange(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $verifier): string
    {
        try {
            // Not retried: the code works only once.
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->post(config('marketplace.oidc.token_url'), [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => route('auth.marketplace.callback'),
                    'client_id' => config('marketplace.oidc.client_id'),
                    'client_secret' => config('marketplace.oidc.client_secret'),
                    'code_verifier' => $verifier,
                ]);
        } catch (ConnectionException) {
            throw new SignInFailed(SignInFailure::Unavailable, 'token: no connection');
        }

        if ($response->status() === 400) {
            throw new SignInFailed(SignInFailure::CodeRejected);
        }

        $token = $response->successful() ? $response->json('id_token') : null;

        if (! is_string($token) || $token === '') {
            throw new SignInFailed(SignInFailure::Unavailable, 'token: HTTP '.$response->status());
        }

        return $token;
    }

    /** @throws SignInFailed */
    private function ensureConfigured(): void
    {
        if (! self::isConfigured()) {
            throw new SignInFailed(SignInFailure::NotConfigured);
        }
    }
}
