<?php

namespace App\Modules\Enrollments\Jobs;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Every practice with a package. It runs daily, because much of what decides about a course changes
 * without anyone acting on a person: a date is reached, a course is published, a package starts.
 */
class ApplyAllRules implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    public function __construct()
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        Company::query()->where('status', CompanyStatus::Active)
            ->whereHas('entitlements', fn (Builder $entitlement) => $entitlement->effective())
            ->select('id')->eachById(fn (Company $company) => ApplyCompanyRules::dispatch($company->id), 500);
    }
}
