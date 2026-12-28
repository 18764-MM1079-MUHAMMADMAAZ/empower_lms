<?php

namespace App\Modules\Companies\Actions;

use App\Models\User;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * What a practice decides about its own people. It touches only the practice's own reason: a
 * suspension that came from the Marketplace or from Empower stays.
 */
class ManageMembership
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly SuspendMembership $suspend,
        private readonly LiftSuspension $lift,
    ) {}

    /** @throws AuthorizationException */
    public function suspend(CompanyMember $member, User $by): CompanyMember
    {
        return $this->change($member, $by, fn (): CompanyMember => $this->suspend->handle($member, SuspensionReason::RemovedByCompany, $by));
    }

    /**
     * The member can still be suspended afterwards, for another reason.
     *
     * @throws AuthorizationException
     */
    public function reactivate(CompanyMember $member, User $by): CompanyMember
    {
        return $this->change($member, $by, fn (): CompanyMember => $this->lift->handle($member, SuspensionReason::RemovedByCompany, $by));
    }

    /** Nobody suspends themselves, and only an admin decides about an admin. */
    public function allows(CompanyMember $member, User $by): bool
    {
        $needed = in_array(AccessRole::CompanyAdmin, $this->access->rolesOf($member), true)
            ? CompanyPermission::ManageRoles
            : CompanyPermission::ManageMembers;

        return $member->user_id !== $by->id && $this->access->allows($by, $member->company_id, $needed);
    }

    /**
     * @param  callable(): CompanyMember  $change
     *
     * @throws AuthorizationException
     */
    private function change(CompanyMember $member, User $by, callable $change): CompanyMember
    {
        return DB::transaction(function () use ($member, $by, $change): CompanyMember {
            // One at a time per company: two admins cannot suspend each other in the same moment.
            Company::query()->lockForUpdate()->findOrFail($member->company_id);

            if (! $this->allows($member, $by)) {
                throw new AuthorizationException('You cannot change this membership.');
            }

            return $change();
        });
    }
}
