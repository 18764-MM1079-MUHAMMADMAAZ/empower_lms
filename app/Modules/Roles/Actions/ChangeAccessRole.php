<?php

namespace App\Modules\Roles\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Grants or revokes an access role in the member's own company. Nobody can change their own. */
class ChangeAccessRole
{
    public function __construct(private readonly CompanyAccess $access, private readonly PlatformAccess $platform, private readonly AuditLogger $audit) {}

    /**
     * @param  User|null  $by  null only when the system decides, for example the first admin of a company
     *
     * @throws AuthorizationException
     */
    public function grant(CompanyMember $member, AccessRole $role, ?User $by): void
    {
        $this->change($member, $role, $by, grant: true);
    }

    /** @throws AuthorizationException */
    public function revoke(CompanyMember $member, AccessRole $role, ?User $by): void
    {
        $this->change($member, $role, $by, grant: false);
    }

    /** A sub-admin who decides role requests gives roles that way, but takes none away. */
    private function mayChange(User $by, int $companyId, bool $grant): bool
    {
        return $this->access->allows($by, $companyId, CompanyPermission::ManageRoles) || ($grant && $this->platform->allows($by, PlatformPermission::Approvals));
    }

    /** @throws AuthorizationException */
    private function change(CompanyMember $member, AccessRole $role, ?User $by, bool $grant): void
    {
        DB::transaction(function () use ($member, $role, $by, $grant): void {
            // Company before member, the same order as joining, so that the two cannot block each other.
            $company = Company::query()->lockForUpdate()->findOrFail($member->company_id);
            $member = CompanyMember::query()->with('user')->lockForUpdate()->findOrFail($member->id);

            if ($by !== null && ($by->id === $member->user_id || ! $this->mayChange($by, $member->company_id, $grant))) {
                throw new AuthorizationException('You cannot change this role.');
            }

            if (in_array($role, $this->access->rolesOf($member), true) === $grant) {
                return;
            }

            $this->access->within($member->user, $member->company_id, fn (): User => $grant
                ? $member->user->assignRole($role->value)
                : $member->user->removeRole($role->value));

            if ($grant && $role === AccessRole::CompanyAdmin && $company->initial_admin_assigned_at === null) {
                $company->forceFill(['initial_admin_assigned_at' => now()])->save();
            }

            $this->audit->record(
                $grant ? AuditAction::AccessRoleGranted : AuditAction::AccessRoleRevoked,
                $member, $member->company_id, $by,
                before: $grant ? null : ['role' => $role->value],
                after: $grant ? ['role' => $role->value] : null,
            );
        });
    }
}
