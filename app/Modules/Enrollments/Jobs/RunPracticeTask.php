<?php

namespace App\Modules\Enrollments\Jobs;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Enums\PracticeTask;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/** One regular task for one practice. A practice that cannot learn now is left out: nobody could do what is asked. */
class RunPracticeTask implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    public int $timeout = 180;

    public int $uniqueFor = 3600;

    public function __construct(public readonly PracticeTask $task, public readonly int $companyId) {}

    public static function everywhere(PracticeTask $task): void
    {
        self::ready()->select('id')->eachById(fn (Company $company) => self::dispatch($task, $company->id), 500);
    }

    public function uniqueId(): string
    {
        return "{$this->task->value}-{$this->companyId}";
    }

    public function handle(): void
    {
        $company = self::ready()->find($this->companyId);

        if ($company !== null) {
            app($this->task->action())->handle($company);
        }
    }

    /** @return Builder<Company> */
    private static function ready(): Builder
    {
        return Company::query()->where('status', CompanyStatus::Active)->whereHas('entitlements', fn (Builder $entitlement) => $entitlement->effective());
    }
}
