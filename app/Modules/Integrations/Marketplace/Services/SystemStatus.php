<?php

namespace App\Modules\Integrations\Marketplace\Services;

use App\Modules\Certificates\Models\CertificateSetting;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Integrations\Marketplace\Models\ReconciliationRun;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Scorm\Services\ContentHost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Whether the LMS is set up and working, for platform admins. It never gives the value of a secret. */
class SystemStatus
{
    /** Set by the scheduler every minute. */
    public const string SCHEDULER = 'scheduler.last-seen';

    private const array CONNECTIONS = [
        'Sign-in' => ['marketplace.oidc.issuer', 'marketplace.oidc.client_id', 'marketplace.oidc.client_secret', 'marketplace.oidc.authorize_url', 'marketplace.oidc.token_url', 'marketplace.oidc.jwks_url'],
        'Reading practices and packages' => ['marketplace.api.url', 'marketplace.api.token_url', 'marketplace.api.client_id', 'marketplace.api.client_secret'],
        'Receiving events' => ['marketplace.webhooks.secret'],
    ];

    /** @return array<string, list<string>> the settings that are missing, by connection */
    public function connections(): array
    {
        return array_map(fn (array $keys): array => array_values(array_filter($keys, fn (string $key): bool => blank(config($key)))), self::CONNECTIONS);
    }

    /** @return array{calls: int, failed: int, refused: int, average_ms: int} since that moment */
    public function calls(CarbonImmutable $since): array
    {
        $row = IntegrationLog::query()->toBase()->where('created_at', '>=', $since)->selectRaw(
            "coalesce(sum(direction = 'outgoing'), 0) as calls, coalesce(sum(direction = 'outgoing' and error_code is not null), 0) as failed,
            coalesce(sum(direction = 'incoming' and http_status >= 400), 0) as refused, coalesce(avg(if(direction = 'outgoing', duration_ms, null)), 0) as average_ms")->first();

        return array_map(intval(...), (array) $row);
    }

    /** @return array{events: int, setups: int, run: ?ReconciliationRun} what waits for somebody */
    public function attention(): array
    {
        return [
            'events' => WebhookEvent::query()->where('status', WebhookStatus::Failed)->count(),
            'setups' => ProvisioningRequest::query()->where('status', ProvisioningStatus::Failed)->count(),
            'run' => ReconciliationRun::query()->where('is_dry_run', false)->latest('id')->first(),
        ];
    }

    /** @return array{scheduler: ?CarbonImmutable, waiting: ?int, oldest: ?CarbonImmutable, failed: int} "waiting" and "oldest" are null when the queue is not in the database */
    public function work(): array
    {
        $seen = Cache::get(self::SCHEDULER);
        $usesDatabase = config('queue.connections.'.config('queue.default').'.driver') === 'database';
        $jobs = $usesDatabase ? DB::table(config('queue.connections.'.config('queue.default').'.table'))->where('available_at', '<=', now()->getTimestamp())->selectRaw('count(*) as waiting, min(available_at) as oldest')->first() : null;

        return [
            'scheduler' => is_int($seen) ? CarbonImmutable::createFromTimestamp($seen) : null,
            'waiting' => $jobs === null ? null : (int) $jobs->waiting,
            'oldest' => $jobs?->oldest === null ? null : CarbonImmutable::createFromTimestamp($jobs->oldest),
            'failed' => DB::table(config('queue.failed.table'))->count(),
        ];
    }

    /** @return array<string, string> in words; most are changed on the server */
    public function settings(): array
    {
        return [
            'Address of the LMS' => (string) config('app.url'),
            'Days and times' => config('app.local_timezone'),
            'Nightly comparison' => '3:30, '.config('marketplace.reconcile.timezone'),
            'Loss of access that stops it' => 'more than '.config('marketplace.reconcile.max_loss_percent').'% of practices or people',
            'Anyone can check a certificate number' => CertificateSetting::current()->public_verification ? 'Yes' : 'No',
            'Email' => in_array(config('mail.default'), ['log', 'array'], true) ? 'Not sent, only written to the log' : 'Sent by '.config('mail.default'),
            'Address for SCORM packages' => app(ContentHost::class)->origin() ?? 'Not set, so there are no SCORM lessons',
            'Debug mode' => config('app.debug') ? 'On. It must be off for real users.' : 'Off',
        ];
    }
}
