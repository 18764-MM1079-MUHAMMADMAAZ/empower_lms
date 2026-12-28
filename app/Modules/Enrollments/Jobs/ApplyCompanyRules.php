<?php

namespace App\Modules\Enrollments\Jobs;

use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Actions\ApplyAssignmentRules;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One practice. Waiting twice is pointless, but a change made while it runs needs another run. */
class ApplyCompanyRules implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    public int $timeout = 300;

    /** A lost job must not block the next ones for ever. */
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $companyId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->companyId;
    }

    public function handle(ApplyAssignmentRules $rules): void
    {
        $rules->forCompany(Company::query()->findOrFail($this->companyId));
    }
}
