<?php

namespace App\Modules\Integrations\Marketplace\Jobs;

use App\Models\User;
use App\Modules\Integrations\Marketplace\Actions\ReconcileAccess;
use App\Modules\Integrations\Marketplace\Models\ReconciliationRun;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A run that a platform admin asked for on the page. */
class RunReconciliation implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public readonly int $userId, public readonly bool $isDryRun, public readonly ?int $approvedRunId = null)
    {
        $this->onQueue('integration');
    }

    public function handle(ReconcileAccess $reconcile, PlatformAccess $platform): void
    {
        $user = User::query()->findOrFail($this->userId);

        // It may have waited; the right can be gone by now.
        if ($platform->allows($user, PlatformPermission::Reconciliation)) {
            $reconcile->handle($this->isDryRun, $user, $this->approvedRunId === null ? null : ReconciliationRun::query()->find($this->approvedRunId));
        }
    }
}
