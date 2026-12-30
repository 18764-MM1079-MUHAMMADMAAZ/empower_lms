<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Models\User;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Jobs\RunReconciliation;
use App\Modules\Integrations\Marketplace\Models\ReconciliationRun;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** A platform admin asks for a comparison. It runs in the queue. */
class StartReconciliation
{
    public function __construct(private readonly PlatformAccess $platform) {}

    /**
     * @param  ReconciliationRun|null  $approved  a stopped run whose loss of access they accept
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $by, bool $isDryRun, ?ReconciliationRun $approved = null): void
    {
        if (! $this->platform->allows($by, PlatformPermission::Reconciliation)) {
            throw new AuthorizationException;
        }

        // Only what the last run found. Older numbers say nothing about today.
        if ($approved !== null && ! $this->canApprove($approved)) {
            throw ValidationException::withMessages(['run' => 'A newer comparison exists. Look at that one first.']);
        }

        RunReconciliation::dispatch($by->id, $isDryRun, $approved?->id);
    }

    public function canApprove(ReconciliationRun $run): bool
    {
        return $run->status === ReconciliationStatus::Stopped && ! $run->is_dry_run && ReconciliationRun::query()->where('is_dry_run', false)->max('id') === $run->id;
    }
}
