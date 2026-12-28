<?php

namespace App\Modules\Integrations\Marketplace\Http;

use App\Http\Controllers\Controller;
use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use App\Modules\Integrations\Marketplace\Jobs\ProcessWebhookEvent;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Integrations\Marketplace\Services\WebhookSignature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Takes in events of the Marketplace: checks the signature, keeps the event and answers at once. The
 * work happens in the queue. What is refused is counted, and its content is not kept.
 */
class WebhookController extends Controller
{
    private const int MAX_BYTES = 262_144;

    private const int REFUSED_LOGS_A_MINUTE = 10;

    public function __invoke(Request $request, WebhookSignature $signature): JsonResponse
    {
        $started = hrtime(true);
        [$status, $answer, $failure] = $this->receive($request, $signature);

        // Anyone can send what is refused, so only some of it is written down.
        if ($status >= 400 && ! RateLimiter::attempt('webhook-refused:'.$request->ip(), self::REFUSED_LOGS_A_MINUTE, fn (): bool => true)) {
            return response()->json(['status' => $answer], $status);
        }

        rescue(fn () => IntegrationLog::query()->create([
            'correlation_id' => (string) Str::uuid(),
            'direction' => 'incoming',
            'operation' => 'webhook',
            'attempt' => 1,
            'http_status' => $status,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'error_code' => $failure,
        ]));

        return response()->json(['status' => $answer], $status);
    }

    /** @return array{int, string, ?MarketplaceFailure} */
    private function receive(Request $request, WebhookSignature $signature): array
    {
        if ($signature->secrets() === []) {
            return [503, 'not_configured', MarketplaceFailure::NotConfigured];
        }

        $body = $request->getContent();

        if (strlen($body) > self::MAX_BYTES) {
            return [413, 'too_large', MarketplaceFailure::InvalidResponse];
        }

        if (! $signature->isValid((string) $request->header('X-Empower-Timestamp'), (string) $request->header('X-Empower-Signature'), $body)) {
            return [401, 'bad_signature', MarketplaceFailure::NotAuthorized];
        }

        $event = json_decode($body, true);
        $id = is_array($event) ? ($event['event_id'] ?? null) : null;
        $type = is_array($event) ? ($event['type'] ?? null) : null;

        // The header is not covered by the signature, so it has to agree with the body.
        if (! is_string($id) || preg_match('/\A[\x21-\x7E]{1,100}\z/', $id) !== 1 || $id !== $request->header('X-Empower-Event-Id')
            || ! is_string($type) || preg_match('/\A[a-z_.]{1,60}\z/', $type) !== 1 || ! is_array($event['data'] ?? null)) {
            return [422, 'invalid_event', MarketplaceFailure::InvalidResponse];
        }

        $reason = $event['reason'] ?? null;

        try {
            $kept = (new WebhookEvent)->forceFill([
                'external_event_id' => $id,
                'type' => $type,
                'reason' => is_string($reason) ? Str::limit($reason, 100, '') : null,
                'payload' => $event['data'],
                'status' => WebhookStatus::Received,
                'received_at' => now(),
            ]);
            $kept->save();
        } catch (UniqueConstraintViolationException) {
            return [200, 'already_received', null];
        }

        ProcessWebhookEvent::dispatch($kept->id);

        return [202, 'accepted', null];
    }
}
