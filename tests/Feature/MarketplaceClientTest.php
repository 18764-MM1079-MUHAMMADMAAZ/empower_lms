<?php

namespace Tests\Feature;

use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Integrations\Marketplace\Data\PracticeRecord;
use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Services\MarketplaceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class MarketplaceClientTest extends TestCase
{
    use RefreshDatabase;

    private FakeMarketplace $marketplace;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->marketplace = new FakeMarketplace;
        $this->marketplace->practices['talkehr/1011163'] = FakeMarketplace::practiceExample();
    }

    private function lookUp(string $id = '1011163', MarketplacePartner $partner = MarketplacePartner::TalkEhr): ?PracticeRecord
    {
        return app(MarketplaceClient::class)->practice($partner, $id);
    }

    private function assertFails(MarketplaceFailure $failure): void
    {
        try {
            $this->lookUp();
            $this->fail('The lookup succeeded.');
        } catch (MarketplaceRequestFailed $e) {
            $this->assertSame($failure, $e->failure);
        }
    }

    public function test_it_reads_a_practice_and_its_purchases(): void
    {
        $record = $this->lookUp();

        $this->assertSame(['Example Clinic', 'TX'], [$record->practice->name, $record->practice->state]);
        $this->assertCount(1, $record->entitlements);
        $this->assertSame(['order:8812', 14, EntitlementStatus::Active, null], [$record->entitlements[0]->externalId, $record->entitlements[0]->version, $record->entitlements[0]->status, $record->entitlements[0]->endsAt]);
        $this->assertSame('2026-12-01T00:00:00+00:00', $record->entitlements[0]->startsAt->format('c'));
    }

    public function test_an_unknown_practice_is_not_an_error(): void
    {
        $this->assertNull($this->lookUp(partner: MarketplacePartner::CareCloud));
        $this->assertNull(IntegrationLog::query()->latest('id')->first()->error_code);
    }

    public function test_an_id_cannot_change_the_address(): void
    {
        $this->assertNull($this->lookUp('..'));
        Http::assertNothingSent();

        $this->assertNull($this->lookUp('1/../2?x=#'));
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/practices/talkehr/1%2F..%2F2%3Fx%3D%23'));
    }

    public function test_the_token_is_reused_and_kept_encrypted(): void
    {
        $this->lookUp();
        $this->lookUp();
        $this->assertSame(1, $this->marketplace->apiTokensIssued);
        $this->assertStringNotContainsString('api-token-1', Cache::get('marketplace.api.token'));

        $this->travel(15)->minutes();
        $this->lookUp();
        $this->assertSame(2, $this->marketplace->apiTokensIssued);
    }

    public function test_a_kept_token_that_cannot_be_read_is_replaced(): void
    {
        Cache::put('marketplace.api.token', 'made with another application key', 600);

        $this->assertNotNull($this->lookUp());
        $this->assertSame(1, $this->marketplace->apiTokensIssued);
    }

    public function test_a_withdrawn_token_is_replaced_once(): void
    {
        $this->lookUp();
        $this->marketplace->apiToken = 'api-token-2';
        $this->assertNotNull($this->lookUp());

        $this->marketplace->apiFailures = [401, 401, 401];
        $this->assertFails(MarketplaceFailure::NotAuthorized);
        $this->assertCount(1, $this->marketplace->apiFailures);
    }

    public function test_wrong_credentials_fail_without_repeating_the_login_endlessly(): void
    {
        config(['marketplace.api.client_secret' => 'wrong']);

        $this->assertFails(MarketplaceFailure::NotAuthorized);
        $this->assertLessThanOrEqual(2, $this->marketplace->apiTokensIssued);
    }

    /** @return array<string, array{int|string}> */
    public static function temporaryFailures(): array
    {
        return ['no connection' => ['down'], 'server error' => [503], 'too many requests' => [429]];
    }

    #[DataProvider('temporaryFailures')]
    public function test_a_temporary_failure_is_tried_once_more(int|string $failure): void
    {
        $this->marketplace->apiFailures = [$failure];
        $this->assertNotNull($this->lookUp());

        $this->marketplace->apiFailures = [$failure, $failure, $failure];
        try {
            $this->lookUp();
            $this->fail('The lookup succeeded.');
        } catch (MarketplaceRequestFailed $e) {
            $this->assertTrue($e->failure->isTemporary());
        }
        $this->assertCount(1, $this->marketplace->apiFailures);
        Sleep::assertSleptTimes(2);
    }

    public function test_other_statuses_are_not_tried_again(): void
    {
        $this->marketplace->apiFailures = [302, 200];

        $this->assertFails(MarketplaceFailure::UnexpectedStatus);
        $this->assertCount(1, $this->marketplace->apiFailures);
    }

    /** @return array<string, array{string, mixed}> */
    public static function brokenAnswers(): array
    {
        return [
            'no practice' => ['practice', null],
            'another practice' => ['practice.id', '999'],
            'number as id' => ['practice.id', 1011163],
            'another partner' => ['practice.partner', 'cch'],
            'unknown partner' => ['practice.partner', 'other'],
            'state in words' => ['practice.state', 'Texas'],
            'no purchases field' => ['entitlements', null],
            'purchases not a list' => ['entitlements', ['a' => []]],
            'unknown status' => ['entitlements.0.status', 'paused'],
            'unknown scope' => ['entitlements.0.access_scope', 'seat_based'],
            'version as text' => ['entitlements.0.version', '14'],
            'no start' => ['entitlements.0.starts_at', null],
            'date without a time zone' => ['entitlements.0.starts_at', '2026-12-01T00:00:00'],
            'impossible date' => ['entitlements.0.ends_at', '2026-02-31T00:00:00Z'],
            'relative date' => ['entitlements.0.ends_at', 'tomorrow'],
        ];
    }

    #[DataProvider('brokenAnswers')]
    public function test_an_answer_outside_the_contract_is_refused_as_a_whole(string $field, mixed $value): void
    {
        $answer = FakeMarketplace::practiceExample();
        data_set($answer, $field, $value);
        $this->marketplace->practices['talkehr/1011163'] = $answer;

        $this->assertFails(MarketplaceFailure::InvalidResponse);
    }

    public function test_every_attempt_is_logged_without_private_data(): void
    {
        $this->marketplace->apiFailures = [503];
        $this->lookUp();

        $logs = IntegrationLog::query()->orderBy('id')->get();
        $this->assertSame([['token', 200, null], ['practice.show', 503, MarketplaceFailure::ServerError], ['practice.show', 200, null]],
            $logs->map(fn (IntegrationLog $log): array => [$log->operation, $log->http_status, $log->error_code])->all());
        $this->assertCount(1, $logs->pluck('correlation_id')->unique());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Correlation-Id', $logs[0]->correlation_id));
        $this->assertStringNotContainsString('1011163', $logs->toJson());
        $this->assertStringNotContainsString('api-token', $logs->toJson());
    }

    public function test_a_broken_log_does_not_stop_the_lookup(): void
    {
        IntegrationLog::creating(fn () => throw new \RuntimeException('Log is full.'));

        try {
            $this->assertNotNull($this->lookUp());
        } finally {
            IntegrationLog::flushEventListeners();
        }
    }

    public function test_old_log_entries_are_removed(): void
    {
        $this->lookUp();
        $this->travel(91)->days();
        $this->artisan('model:prune', ['--model' => [IntegrationLog::class]])->assertSuccessful();

        $this->assertDatabaseEmpty('integration_logs');
    }

    public function test_nothing_is_sent_until_it_is_configured(): void
    {
        config(['marketplace.api.client_id' => null]);

        $this->assertFails(MarketplaceFailure::NotConfigured);
        Http::assertNothingSent();
    }
}
