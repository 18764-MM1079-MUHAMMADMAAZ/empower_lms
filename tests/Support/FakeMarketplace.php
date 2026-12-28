<?php

namespace Tests\Support;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Stands in for Empower Marketplace, following the proposed contract (discovery, section 10). It
 * signs real tokens, checks the PKCE verifier and answers API calls that carry a valid token.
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

    public const API_CLIENT_ID = 'lms-api-test';

    public const API_CLIENT_SECRET = 'not-a-real-api-secret';

    /** @var array<string, array<string, mixed>> practices the API knows, by "partner/id" */
    public array $practices = [];

    /** @var list<array<string, mixed>> what the list of entitlements has */
    public array $entitlements = [];

    /** As a value in $pageChanges: the answer does not have this field. */
    public const LEFT_OUT = '(left out)';

    /** @var list<array<string, mixed>> replaces fields of each page of the list, in order */
    public array $pageChanges = [];

    public int $pageSize = 2;

    /** @var array<int|string, array<string, mixed>|null> state by user ID; others are active, null leaves one out */
    public array $users = [];

    /** @var list<int|string> answers given before the normal ones: an HTTP status, or "down" */
    public array $apiFailures = [];

    /** @var int|null the number of the API call from which on the server fails */
    public ?int $failFromCall = null;

    private int $apiCalls = 0;

    public string $apiToken = 'api-token-1';

    public int $apiTokenSeconds = 900;

    public int $apiTokensIssued = 0;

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

        config(['marketplace.api' => [
            'url' => self::URL.'/api/lms/v1',
            'token_url' => self::URL.'/oauth/token',
            'client_id' => self::API_CLIENT_ID,
            'client_secret' => self::API_CLIENT_SECRET,
        ]]);

        Http::preventStrayRequests();
        Http::fake([
            self::URL.'/oidc/jwks' => function () {
                $this->keyDownloads++;

                return Http::response(['keys' => array_map(fn (string $id): array => self::key($id)['jwk'], $this->publishedKeys)]);
            },
            self::URL.'/oauth/token' => fn (Request $request) => $this->tokenReply($request->data()),
            self::URL.'/api/lms/v1/entitlements*' => fn (Request $request) => $this->refusal($request) ?? $this->listReply($request),
            self::URL.'/api/lms/v1/users/status' => fn (Request $request) => $this->refusal($request) ?? $this->usersReply($request),
            self::URL.'/api/lms/v1/practices/*' => fn (Request $request) => $this->practiceReply($request),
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

    /** @return array<string, mixed> the example practice of the contract */
    public static function practiceExample(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/marketplace/practice.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function listReply(Request $request): mixed
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $page = (int) str_replace('page-', '', $query['cursor'] ?? 'page-0');
        $hasMore = count($this->entitlements) > ($page + 1) * $this->pageSize;

        return Http::response(array_filter(($this->pageChanges[$page] ?? []) + [
            'snapshot_id' => 'snapshot-1',
            'total' => count($this->entitlements),
            'next_cursor' => $hasMore ? 'page-'.($page + 1) : null,
            'entitlements' => array_slice($this->entitlements, $page * $this->pageSize, $this->pageSize),
        ], fn (mixed $value): bool => $value !== self::LEFT_OUT));
    }

    private function usersReply(Request $request): mixed
    {
        $users = array_map(fn (string $id): ?array => array_key_exists($id, $this->users) && $this->users[$id] === null ? null
            : ($this->users[$id] ?? []) + ['user_id' => $id, 'status' => 'active', 'lms_access' => true, 'version' => 1], $request->data()['user_ids']);

        return Http::response(['users' => array_values(array_filter($users))]);
    }

    /** A failure, or null when the request may be answered. */
    private function refusal(Request $request): mixed
    {
        $this->apiCalls++;
        $failure = array_shift($this->apiFailures) ?? ($this->failFromCall !== null && $this->apiCalls >= $this->failFromCall ? 500 : null);

        if ($failure !== null) {
            return $failure === 'down' ? Http::failedConnection()($request) : Http::response(['error' => 'x'], $failure, $failure === 302 ? ['Location' => 'https://elsewhere.test/'] : []);
        }

        if (! $request->hasHeader('Authorization', 'Bearer '.$this->apiToken)) {
            return Http::response(['error' => 'invalid_token'], 401);
        }

        return null;
    }

    private function practiceReply(Request $request): mixed
    {
        $refusal = $this->refusal($request);

        if ($refusal !== null) {
            return $refusal;
        }

        $practice = $this->practices[str($request->url())->after('/practices/')->toString()] ?? null;

        return $practice === null ? Http::response(['error' => 'not_found'], 404) : Http::response($practice);
    }

    /** @param  array<string, string>  $data */
    private function tokenReply(array $data): mixed
    {
        if ($data['grant_type'] === 'client_credentials') {
            $this->apiTokensIssued++;

            return $data['client_id'] === self::API_CLIENT_ID && $data['client_secret'] === self::API_CLIENT_SECRET && $data['scope'] === 'lms.sync'
                ? Http::response(['access_token' => $this->apiToken, 'token_type' => 'Bearer', 'expires_in' => $this->apiTokenSeconds])
                : Http::response(['error' => 'invalid_client'], 401);
        }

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
