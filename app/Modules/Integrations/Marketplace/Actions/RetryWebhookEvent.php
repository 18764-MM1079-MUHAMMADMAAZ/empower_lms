<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use App\Modules\Integrations\Marketplace\Jobs\ProcessWebhookEvent;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class RetryWebhookEvent
{
    public function __construct(private readonly PlatformAccess $platform, private readonly AuditLogger $audit) {}

    /** @throws AuthorizationException */
    public function handle(WebhookEvent $event, User $by): void
    {
        if (! $this->platform->allows($by, PlatformPermission::Events)) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($event, $by): void {
            $event = WebhookEvent::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->canRetry()) {
                $event->forceFill(['status' => WebhookStatus::Received, 'updated_at' => now()])->save();
                $this->audit->record(AuditAction::WebhookEventRetried, $event, actor: $by);
                ProcessWebhookEvent::dispatch($event->id);
            }
        });
    }
}
