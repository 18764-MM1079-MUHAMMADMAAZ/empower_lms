<?php

namespace App\Modules\Policies\Jobs;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Policies\Actions\RemindOfPolicies;
use App\Modules\Policies\Models\Policy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/** Tells the people of one practice that a policy was published. Only once: a second try could send emails twice. */
class AskForPolicy implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $companyId, public readonly int $policyId) {}

    public static function everywhere(Policy $policy): void
    {
        self::ready()->when($policy->owner_company_id !== null, fn (Builder $company) => $company->whereKey($policy->owner_company_id))->pluck('id')
            ->each(fn (int $companyId) => self::dispatch($companyId, $policy->id)->afterCommit());
    }

    public function handle(RemindOfPolicies $remind): void
    {
        $company = self::ready()->find($this->companyId);

        if ($company !== null) {
            $remind->ask($company, Policy::query()->inForceFor($company)->whereKey($this->policyId)->get());
        }
    }

    /** @return Builder<Company> */
    private static function ready(): Builder
    {
        return Company::query()->where('status', CompanyStatus::Active)->whereHas('entitlements', fn (Builder $entitlement) => $entitlement->effective());
    }
}
