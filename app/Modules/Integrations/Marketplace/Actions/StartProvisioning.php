<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Jobs\FinishProvisioning;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Integrations\Marketplace\Notifications\ProvisioningNeedsAttention;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Models\TrainingRole;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Starts, retries and gives up on provisioning. The work itself is in ProvisionMember. */
class StartProvisioning
{
    public function __construct(
        private readonly ProvisionMember $provision,
        private readonly PlatformAccess $platform,
        private readonly AuditLogger $audit,
    ) {}

    /** Tries at once; when that does not work, the queue carries on. */
    public function start(MarketplaceIdentity $identity, TrainingRoleKey $role, TrainingRoleSource $source, ?Invitation $invitation = null): ProvisioningRequest
    {
        $request = ProvisioningRequest::query()->where('pending_key', ProvisioningRequest::pendingKey($identity))->first();

        // Already on its way, for example after a double click.
        if ($request !== null) {
            return $request;
        }

        $request = (new ProvisioningRequest)->forceFill([
            'external_user_id' => $identity->subject,
            'partner' => $identity->practice->partner,
            'external_practice_id' => $identity->practice->id,
            'claims' => $identity->toClaims(),
            'training_role_id' => TrainingRole::query()->where('key', $role)->where('is_active', true)->sole()->id,
            'role_source' => $source,
            'invitation_id' => $invitation?->id,
            'status' => ProvisioningStatus::Pending,
            'pending_key' => ProvisioningRequest::pendingKey($identity),
        ]);
        $request->save();

        try {
            $this->provision->handle($request);
        } catch (Throwable $e) {
            if ($e instanceof MarketplaceRequestFailed && ! $e->failure->isTemporary()) {
                $this->giveUp($request);
            } else {
                FinishProvisioning::dispatch($request->id)->delay(now()->addMinute());
            }

            report($e);
        }

        return $request->refresh();
    }

    /** @throws AuthorizationException */
    public function retry(ProvisioningRequest $request, User $by): void
    {
        if (! $this->platform->allows($by, PlatformPermission::Setups)) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($request, $by): void {
            $request = ProvisioningRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($request->status !== ProvisioningStatus::Failed) {
                return;
            }

            $key = ProvisioningRequest::pendingKey(MarketplaceIdentity::fromClaims($request->claims));

            // They signed in again meanwhile and that request is still running.
            if (ProvisioningRequest::query()->where('pending_key', $key)->exists()) {
                return;
            }

            $request->forceFill(['status' => ProvisioningStatus::Pending, 'pending_key' => $key, 'completed_at' => null])->save();
            $this->audit->record(AuditAction::ProvisioningRetried, $request, actor: $by);
            FinishProvisioning::dispatch($request->id);
        });
    }

    public function giveUp(ProvisioningRequest $request): void
    {
        $request->refresh();

        if ($request->status !== ProvisioningStatus::Pending) {
            return;
        }

        $request->finish(ProvisioningStatus::Failed);
        Notification::send($this->platform->peopleWith(PlatformPermission::Setups), new ProvisioningNeedsAttention);
    }
}
