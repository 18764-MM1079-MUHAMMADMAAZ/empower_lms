<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Enums\SignInFailure;
use App\Modules\Identity\Exceptions\SignInFailed;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Checks an ID token from the Marketplace: signature, issuer, audience, times and nonce. */
class IdTokenVerifier
{
    private const ALGORITHM = 'RS256';

    private const CLOCK_DIFFERENCE_SECONDS = 60;

    private const KEYS_CACHE = 'marketplace.oidc.keys';

    /**
     * @return array<string, mixed>
     *
     * @throws SignInFailed
     */
    public function verify(#[\SensitiveParameter] string $token, string $nonce): array
    {
        $key = $this->keyFor($token);

        try {
            JWT::$leeway = self::CLOCK_DIFFERENCE_SECONDS;
            $claims = json_decode(json_encode(JWT::decode($token, $key), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new SignInFailed(SignInFailure::InvalidToken, class_basename($e));
        }

        // The library checks these times only when they are present.
        if (! is_int($claims['exp'] ?? null) || ! is_int($claims['iat'] ?? null)) {
            throw new SignInFailed(SignInFailure::InvalidToken, 'times');
        }

        if (($claims['iss'] ?? null) !== config('marketplace.oidc.issuer')) {
            throw new SignInFailed(SignInFailure::InvalidToken, 'issuer');
        }

        if (($claims['aud'] ?? null) !== config('marketplace.oidc.client_id')) {
            throw new SignInFailed(SignInFailure::InvalidToken, 'audience');
        }

        if (! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce'])) {
            throw new SignInFailed(SignInFailure::InvalidToken, 'nonce');
        }

        return $claims;
    }

    /** @throws SignInFailed */
    private function keyFor(#[\SensitiveParameter] string $token): Key
    {
        $header = json_decode((string) base64_decode(strtr(explode('.', $token)[0], '-_', '+/')), true);
        $keyId = is_array($header) ? ($header['kid'] ?? null) : null;

        if (! is_string($keyId) || $keyId === '') {
            throw new SignInFailed(SignInFailure::InvalidToken, 'key id');
        }

        $keySet = Cache::get(self::KEYS_CACHE);

        // The Marketplace may have changed its key. Made-up key IDs must not cause a request each.
        if ($keySet === null || (! isset($this->usableKeys($keySet)[$keyId]) && Cache::add(self::KEYS_CACHE.'.refreshed', true, 60))) {
            $keySet = $this->download();
        }

        return $this->usableKeys($keySet)[$keyId] ?? throw new SignInFailed(SignInFailure::InvalidToken, 'unknown key');
    }

    /**
     * @return array<string, mixed>
     *
     * @throws SignInFailed
     */
    private function download(): array
    {
        try {
            $response = Http::connectTimeout(5)->timeout(10)->withoutRedirecting()->acceptJson()->get(config('marketplace.oidc.jwks_url'));
        } catch (ConnectionException) {
            throw new SignInFailed(SignInFailure::Unavailable, 'keys: no connection');
        }

        $keySet = $response->json();

        if (! $response->successful() || ! is_array($keySet) || ! is_array($keySet['keys'] ?? null)) {
            throw new SignInFailed(SignInFailure::Unavailable, 'keys: HTTP '.$response->status());
        }

        Cache::put(self::KEYS_CACHE, $keySet, now()->addHour());

        return $keySet;
    }

    /**
     * Only RSA keys for RS256: the algorithm is ours to choose, never the token's.
     *
     * @param  array<string, mixed>  $keySet
     * @return array<string, Key>
     *
     * @throws SignInFailed
     */
    private function usableKeys(array $keySet): array
    {
        $keys = array_values(array_filter($keySet['keys'], fn (mixed $key): bool => is_array($key)
            && ($key['kty'] ?? null) === 'RSA'
            && ($key['alg'] ?? self::ALGORITHM) === self::ALGORITHM
            && ($key['use'] ?? 'sig') === 'sig'
            && is_string($key['kid'] ?? null)));

        try {
            return $keys === [] ? [] : JWK::parseKeySet(['keys' => $keys], self::ALGORITHM);
        } catch (Throwable $e) {
            throw new SignInFailed(SignInFailure::InvalidToken, 'keys: '.class_basename($e));
        }
    }
}
