<?php

namespace App\Modules\Integrations\Marketplace\Services;

use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Integrations\Marketplace\Data\EntitlementList;
use App\Modules\Integrations\Marketplace\Data\EntitlementPage;
use App\Modules\Integrations\Marketplace\Data\PracticeRecord;
use App\Modules\Integrations\Marketplace\Data\UserRecord;
use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Reads from the Marketplace with the LMS's own credentials, following the proposed contract
 * (discovery, section 10.2). It tries twice, quickly, because someone may be waiting; a queued job
 * takes care of longer outages.
 */
class MarketplaceClient
{
    /** The most IDs that one question about people may have. */
    public const int USERS_AT_ONCE = 200;

    private const int PAGE_SIZE = 500;

    private const ATTEMPTS = 2;

    private const PAUSE_MILLISECONDS = 300;

    private const TOKEN_CACHE = 'marketplace.api.token';

    /**
     * The practice and its purchases, or null when the Marketplace does not know it.
     *
     * @throws MarketplaceRequestFailed
     */
    public function practice(MarketplacePartner $partner, string $id): ?PracticeRecord
    {
        // These would change the address instead of naming a practice.
        if (in_array($id, ['', '.', '..'], true)) {
            return null;
        }

        $response = $this->get('practice.show', "/practices/{$partner->value}/".rawurlencode($id));

        if ($response->status() === 404) {
            return null;
        }

        $record = PracticeRecord::fromResponse($response->json());

        if ($record->practice->partner !== $partner || $record->practice->id !== $id) {
            throw new MarketplaceRequestFailed(MarketplaceFailure::InvalidResponse, 'another practice');
        }

        return $record;
    }

    /**
     * The whole list, or an exception. A page that is missing, twice there or from another moment makes
     * it worthless: the LMS would take away access that people have.
     *
     * @throws MarketplaceRequestFailed
     */
    public function entitlements(): EntitlementList
    {
        $entries = $cursors = [];
        [$cursor, $first, $received] = [null, null, 0];

        do {
            $query = http_build_query(array_filter(['limit' => self::PAGE_SIZE, 'cursor' => $cursor], fn (mixed $value): bool => $value !== null));
            $page = EntitlementPage::fromResponse($this->found($this->get('entitlements.list', '/entitlements?'.$query), 'entitlements.list')->json());
            $first ??= $page;

            if ($page->snapshotId !== $first->snapshotId || $page->total !== $first->total) {
                throw new MarketplaceRequestFailed(MarketplaceFailure::IncompleteList, 'the list changed on the way');
            }

            foreach ($page->entries as $entry) {
                $entries[$entry->entitlements[0]->externalId] = $entry;
                $received++;
            }

            $cursor = $page->nextCursor;

            // The same page again would go on for ever.
            if ($cursor !== null && in_array($cursor, $cursors, true)) {
                throw new MarketplaceRequestFailed(MarketplaceFailure::IncompleteList, 'a page came twice');
            }

            $cursors[] = $cursor;
        } while ($cursor !== null);

        if ($received !== $first->total || count($entries) !== $first->total) {
            throw new MarketplaceRequestFailed(MarketplaceFailure::IncompleteList, 'the number does not match');
        }

        return new EntitlementList($first->snapshotId, $entries);
    }

    /**
     * The state of each of these people, or an exception. Someone left out of the answer is not taken
     * for deleted.
     *
     * @param  list<string>  $ids  Marketplace user IDs, at most USERS_AT_ONCE
     * @return array<string, UserRecord> by user ID
     *
     * @throws MarketplaceRequestFailed
     */
    public function userStatus(array $ids): array
    {
        $body = $this->found($this->request('users.status', fn (PendingRequest $http, string $url): Response => $http->post($url.'/users/status', ['user_ids' => $ids])), 'users.status')->json();
        $users = is_array($body) ? ($body['users'] ?? null) : null;

        if (! is_array($users)) {
            throw new MarketplaceRequestFailed(MarketplaceFailure::InvalidResponse, 'users');
        }

        $records = [];

        foreach ($users as $user) {
            $record = UserRecord::fromArray($user);
            $records[$record->id] = $record;
        }

        // Array keys turn "53" into a number.
        $known = array_map(strval(...), array_keys($records));

        if (count($users) !== count($ids) || array_diff($ids, $known) !== [] || array_diff($known, $ids) !== []) {
            throw new MarketplaceRequestFailed(MarketplaceFailure::IncompleteList, 'users');
        }

        return $records;
    }

    public function isConfigured(): bool
    {
        $config = config('marketplace.api');

        return filled($config['url']) && filled($config['client_id']) && filled($config['client_secret']);
    }

    /** @throws MarketplaceRequestFailed */
    private function found(Response $response, string $operation): Response
    {
        return $response->status() === 404 ? throw new MarketplaceRequestFailed(MarketplaceFailure::UnexpectedStatus, $operation) : $response;
    }

    /** @throws MarketplaceRequestFailed */
    private function get(string $operation, string $path): Response
    {
        return $this->request($operation, fn (PendingRequest $http, string $url): Response => $http->get($url.$path));
    }

    /**
     * @param  Closure(PendingRequest, string): Response  $request  gets the address of the API
     *
     * @throws MarketplaceRequestFailed
     */
    private function request(string $operation, Closure $request): Response
    {
        if (! $this->isConfigured()) {
            throw new MarketplaceRequestFailed(MarketplaceFailure::NotConfigured);
        }

        $correlationId = (string) Str::uuid();
        $call = fn (): Response => $this->send($operation, $correlationId,
            fn (PendingRequest $http): Response => $request($http->withToken($this->token($correlationId)), config('marketplace.api.url')), accept404: true);

        try {
            return $call();
        } catch (MarketplaceRequestFailed $e) {
            if ($e->failure !== MarketplaceFailure::NotAuthorized || ! Cache::forget(self::TOKEN_CACHE)) {
                throw $e;
            }

            // The kept token may have been withdrawn early: once more with a new one.
            return $call();
        }
    }

    /** @throws MarketplaceRequestFailed */
    private function token(string $correlationId): string
    {
        $kept = Cache::get(self::TOKEN_CACHE);

        if (is_string($kept)) {
            try {
                return Crypt::decryptString($kept);
            } catch (DecryptException) {
                // The application key was changed: get a new token.
            }
        }

        $reply = $this->send('token', $correlationId, fn (PendingRequest $http): Response => $http->asForm()->post(config('marketplace.api.token_url'), [
            'grant_type' => 'client_credentials',
            'client_id' => config('marketplace.api.client_id'),
            'client_secret' => config('marketplace.api.client_secret'),
            'scope' => 'lms.sync',
        ]))->json();

        $token = is_array($reply) ? ($reply['access_token'] ?? null) : null;
        $seconds = is_array($reply) ? ($reply['expires_in'] ?? null) : null;

        if (! is_string($token) || $token === '' || ! is_int($seconds)) {
            throw new MarketplaceRequestFailed(MarketplaceFailure::InvalidResponse, 'token');
        }

        if ($seconds > 60) {
            Cache::put(self::TOKEN_CACHE, Crypt::encryptString($token), $seconds - 60);
        }

        return $token;
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     *
     * @throws MarketplaceRequestFailed
     */
    private function send(string $operation, string $correlationId, Closure $request, bool $accept404 = false): Response
    {
        for ($attempt = 1; ; $attempt++) {
            $http = Http::connectTimeout(3)->timeout(8)->withoutRedirecting()->acceptJson()->withHeaders(['X-Correlation-Id' => $correlationId]);
            $started = hrtime(true);
            $response = null;

            try {
                $response = $request($http);
                $failure = $this->failureOf($response, $accept404);
            } catch (ConnectionException) {
                $failure = MarketplaceFailure::NoConnection;
            }

            // A full or broken log must not stop someone from getting their training.
            rescue(fn () => IntegrationLog::query()->create([
                'correlation_id' => $correlationId,
                'direction' => 'outgoing',
                'operation' => $operation,
                'attempt' => $attempt,
                'http_status' => $response?->status(),
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'error_code' => $failure,
            ]));

            if ($failure === null) {
                return $response;
            }

            if (! $failure->isTemporary() || $attempt >= self::ATTEMPTS) {
                throw new MarketplaceRequestFailed($failure, $operation);
            }

            Sleep::for(self::PAUSE_MILLISECONDS)->milliseconds();
        }
    }

    private function failureOf(Response $response, bool $accept404): ?MarketplaceFailure
    {
        return match (true) {
            $response->status() === 200, $accept404 && $response->status() === 404 => null,
            $response->status() === 429 => MarketplaceFailure::TooManyRequests,
            $response->serverError() => MarketplaceFailure::ServerError,
            in_array($response->status(), [401, 403], true) => MarketplaceFailure::NotAuthorized,
            default => MarketplaceFailure::UnexpectedStatus,
        };
    }
}
