<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Modules\Integrations\Marketplace\Data\PracticeRecord;
use App\Modules\Integrations\Marketplace\Data\UserRecord;
use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Applies the state that an event carries, all or nothing. Running it again changes nothing. */
class ApplyWebhookEvent
{
    public function __construct(private readonly ApplyPracticeState $practices, private readonly ApplyUserState $users) {}

    /** @throws MarketplaceRequestFailed */
    public function handle(WebhookEvent $event): void
    {
        WebhookEvent::query()->whereKey($event->id)->increment('attempts');

        try {
            DB::transaction(function () use ($event): void {
                $event = WebhookEvent::query()->lockForUpdate()->findOrFail($event->id);

                if ($event->status !== WebhookStatus::Received) {
                    return;
                }

                $isKnown = $this->apply($event);
                $event->forceFill(['status' => $isKnown ? WebhookStatus::Processed : WebhookStatus::Ignored, 'processed_at' => now(), 'last_error' => null])->save();
            }, attempts: 3);
        } catch (Throwable $e) {
            WebhookEvent::query()->whereKey($event->id)->update(['last_error' => self::describe($e)]);

            throw $e;
        }
    }

    /** What went wrong, without anything from the message itself. */
    public static function describe(?Throwable $e): string
    {
        return match (true) {
            $e instanceof MarketplaceRequestFailed => str($e->getMessage())->after('Marketplace request failed: ')->limit(100, '')->toString(),
            $e === null => 'unknown',
            default => str(class_basename($e))->limit(100, '')->toString(),
        };
    }

    /** @return bool false when the LMS does not have this practice or person */
    private function apply(WebhookEvent $event): bool
    {
        $data = $event->payload;

        return match ($event->type) {
            'entitlement.changed' => $this->practices->handle(PracticeRecord::fromResponse($data)),
            'practice.changed' => $this->practices->handle($this->practiceOnly($data)),
            'user.changed' => $this->users->handle(UserRecord::fromArray($data)),
            'user.deleted' => $this->users->handle(UserRecord::fromArray(['status' => 'deleted', 'lms_access' => false] + $data)),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MarketplaceRequestFailed
     */
    private function practiceOnly(array $data): PracticeRecord
    {
        $record = PracticeRecord::fromResponse(['practice' => $data['practice'] ?? null, 'entitlements' => []]);

        // Without a version an old event could undo a newer change.
        return $record->version === null ? throw new MarketplaceRequestFailed(MarketplaceFailure::InvalidResponse, 'version') : $record;
    }
}
