<?php

namespace App\Modules\Integrations\Marketplace\Jobs;

use App\Modules\Entitlements\Exceptions\EntitlementBelongsToAnotherCompany;
use App\Modules\Integrations\Marketplace\Actions\ApplyWebhookEvent;
use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Integrations\Marketplace\Notifications\EventNeedsAttention;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Throwable;

class ProcessWebhookEvent implements ShouldQueue
{
    use Queueable;

    /** At once, and then after 1, 5, 15 and 30 minutes more. */
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    public int $timeout = 60;

    public function __construct(public readonly int $eventId)
    {
        $this->onQueue('integration')->afterCommit();
    }

    public function handle(ApplyWebhookEvent $apply): void
    {
        try {
            $apply->handle(WebhookEvent::query()->findOrFail($this->eventId));
        } catch (MarketplaceRequestFailed|EntitlementBelongsToAnotherCompany $e) {
            // The content is wrong. Trying again does not change it.
            $this->fail($e);
        }
    }

    public function failed(?Throwable $e): void
    {
        $event = WebhookEvent::query()->findOrFail($this->eventId);

        if ($event->status !== WebhookStatus::Received) {
            return;
        }

        $event->forceFill(['status' => WebhookStatus::Failed, 'last_error' => ApplyWebhookEvent::describe($e)])->save();
        Notification::send(app(PlatformAccess::class)->peopleWith(PlatformPermission::Events), new EventNeedsAttention);
    }
}
