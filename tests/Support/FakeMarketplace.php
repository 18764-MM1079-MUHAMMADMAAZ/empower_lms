<?php

namespace Tests\Support;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Stands in for Empower Marketplace as the sign-in provider, following the proposed contract
 * (discovery, section 10.1). It signs real tokens and, like the contract, checks the PKCE verifier.
 */
class FakeMarketplace
{
    public const URL = 'https://marketplace.test';

    public const CLIENT_ID = 'empower-lms-test';

    public const CLIENT_SECRET = 'not-a-real-secret';

    /** @var array<string, array{private: string, jwk: array<string, string>}> */
    private static array $keys = [];

    /** @var array<string, array{challenge: string, redirect_uri: string, token: string}> */
    private array $codes = [];

    public string $signingKey = 'key-1';

    /** @var list<string> */
    public array $publishedKeys = ['key-1'];

    public int $keyDownloads = 0;

    public function __construct()
    {
        config(['marketplace.oidc' => [
            'issuer' => self::URL,
            'client_id' => self::CLIENT_ID,
            'client_secret' => self::CLIENT_SECRET,
            'authorize_url' => self::URL.'/oauth/authorize',
            'token_url' => self::URL.'/oauth/token',
            'jwks_url' => self::URL.'/oidc/jwks',
            'logout_url' => self::URL.'/oidc/logout',
        ]]);

        Http::preventStrayRequests();
        Http::fake([
            self::URL.'/oidc/jwks' => function () {
                $this->keyDownloads++;

                return Http::response(['keys' => array_map(fn (string $id): array => self::key($id)['jwk'], $this->publishedKeys)]);
            },
            self::URL.'/oauth/token' => fn (Request $request) => $this->tokenReply($request->data()),
        ]);
    }

    /** @return array<string, mixed> */
    public static function claims(string $fixture = 'client'): array
    {
        return json_decode(file_get_contents(__DIR__."/../Fixtures/marketplace/{$fixture}-claims.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The person approves the sign-in at $authorizeUrl. Returns the query the browser brings back.
     *
     * @param  array<string, mixed>  $claims  replaces claims of the token; null removes one
     * @return array{code: string, state: string}
     */
    public function approve(string $authorizeUrl, array $claims = [], ?string $token = null): array
    {
        parse_str((string) parse_url($authorizeUrl, PHP_URL_QUERY), $query);
        $code = 'code-'.count($this->codes);

        $this->codes[$code] = [
            'challenge' => $query['code_challenge'],
            'redirect_uri' => $query['redirect_uri'],
            'token' => $token ?? $this->token($claims + ['nonce' => $query['nonce']]),
        ];

        return ['code' => $code, 'state' => $query['state']];
    }

    /** @param  array<string, mixed>  $claims */
    public function token(array $claims): string
    {
        $payload = $claims + [
            'iss' => self::URL,
            'aud' => self::CLIENT_ID,
            'iat' => time(),
            'exp' => time() + 300,
        ] + self::claims();

        return JWT::encode(array_filter($payload, fn (mixed $value): bool => $value !== null), self::key($this->signingKey)['private'], 'RS256', $this->signingKey);
    }

    /** @param  array<string, string>  $data */
    private function tokenReply(array $data): mixed
    {
        $grant = $this->codes[$data['code']] ?? null;
        unset($this->codes[$data['code']]);

        $valid = $grant !== null
            && $data['grant_type'] === 'authorization_code'
            && $data['client_id'] === self::CLIENT_ID
            && $data['client_secret'] === self::CLIENT_SECRET
            && $data['redirect_uri'] === $grant['redirect_uri']
            && rtrim(strtr(base64_encode(hash('sha256', $data['code_verifier'], true)), '+/', '-_'), '=') === $grant['challenge'];

        return $valid
            ? Http::response(['access_token' => 'unused-access-token', 'token_type' => 'Bearer', 'id_token' => $grant['token']])
            : Http::response(['error' => 'invalid_grant'], 400);
    }

    /** @return array{private: string, jwk: array<string, string>} */
    public static function key(string $id): array
    {
        return self::$keys[$id] ??= self::generateKey($id);
    }

    /** @return array{private: string, jwk: array<string, string>} */
    private static function generateKey(string $id): array
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $windowsConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';

        // PHP on Windows does not find its own openssl.cnf.
        if (! getenv('OPENSSL_CONF') && is_file($windowsConfig)) {
            $options['config'] = $windowsConfig;
        }

        $key = openssl_pkey_new($options) ?: throw new RuntimeException('Could not make a test key: '.openssl_error_string());
        openssl_pkey_export($key, $private, null, $options);
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

        return ['private' => $private, 'jwk' => ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $id, 'n' => $encode($rsa['n']), 'e' => $encode($rsa['e'])]];
    }
}
