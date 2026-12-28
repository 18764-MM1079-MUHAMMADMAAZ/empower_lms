<?php

namespace App\Modules\Integrations\Marketplace\Jobs;

use App\Modules\Integrations\Marketplace\Actions\ProvisionMember;
use App\Modules\Integrations\Marketplace\Actions\StartProvisioning;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Carries on with a request that could not be finished while the person was waiting. */
class FinishProvisioning implements ShouldQueue
{
    use Queueable;

    /** With the first delay of a minute: after 1, 6, 21 and 51 minutes. */
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [300, 900, 1800];

    public int $timeout = 60;

    public function __construct(public readonly int $requestId)
    {
        $this->onQueue('integration');
    }

    public function handle(ProvisionMember $provision): void
    {
        try {
            $provision->handle(ProvisioningRequest::query()->findOrFail($this->requestId));
        } catch (MarketplaceRequestFailed $e) {
            if ($e->failure->isTemporary()) {
                throw $e;
            }

            // Trying again does not repair wrong credentials or a wrong answer.
            $this->fail($e);
        }
    }

    public function failed(?Throwable $e): void
    {
        app(StartProvisioning::class)->giveUp(ProvisioningRequest::query()->findOrFail($this->requestId));
    }
}
