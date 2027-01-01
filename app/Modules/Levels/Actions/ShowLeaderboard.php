<?php

namespace App\Modules\Levels\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** A Practice Admin decides whether the people of the practice see each other's points. */
class ShowLeaderboard
{
    public function __construct(private readonly CompanyAccess $access, private readonly AuditLogger $audit) {}

    public function mayChange(User $user, int $companyId): bool
    {
        return $this->access->allows($user, $companyId, CompanyPermission::ManageMembers);
    }

    /** @throws AuthorizationException */
    public function handle(Company $company, bool $isShown, User $by): void
    {
        DB::transaction(function () use ($company, $isShown, $by): void {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);

            if (! $this->mayChange($by, $company->id)) {
                throw new AuthorizationException;
            }

            if ($company->shows_leaderboard !== $isShown) {
                $company->forceFill(['shows_leaderboard' => $isShown])->save();
                $this->audit->record(AuditAction::LeaderboardTurned, $company, $company->id, $by, ['shows_leaderboard' => ! $isShown], ['shows_leaderboard' => $isShown]);
            }
        });
    }
}
