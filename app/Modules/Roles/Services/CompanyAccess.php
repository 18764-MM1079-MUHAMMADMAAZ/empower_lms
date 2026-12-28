<?php

namespace App\Modules\Roles\Services;

use App\Models\User;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * The only place that answers "may this user do this in that company?". The company is always named,
 * because the role package keeps one "current" company in memory and could answer for another.
 */
class CompanyAccess
{
    public function __construct(private readonly PlatformAccess $platform) {}

    public function allows(User $user, int $companyId, CompanyPermission $permission): bool
    {
        if ($this->platform->isAdmin($user)) {
            return true;
        }

        return $this->isActiveMember($user, $companyId)
            && $this->within($user, $companyId, fn (): bool => $user->checkPermissionTo($permission->value));
    }

    public function isActiveMember(User $user, int $companyId): bool
    {
        return $user->status === UserStatus::Active
            && CompanyMember::query()
                ->where('user_id', $user->id)
                ->where('company_id', $companyId)
                ->where('membership_status', MembershipStatus::Active)
                ->whereRelation('company', 'status', CompanyStatus::Active)
                ->exists();
    }

    /**
     * Active members who hold a permission themselves; platform admins are not included.
     *
     * @return Collection<int, User>
     */
    public function membersWith(int $companyId, CompanyPermission $permission): Collection
    {
        $active = CompanyMember::query()->where('company_id', $companyId)
            ->where('membership_status', MembershipStatus::Active)
            ->whereRelation('user', 'status', UserStatus::Active)->pluck('user_id');

        return $this->within(new User, $companyId, fn (): Collection => User::permission($permission->value)->whereKey($active)->get());
    }

    /**
     * The roles held in this company, whether or not the membership is active now.
     *
     * @return list<AccessRole>
     */
    public function rolesOf(CompanyMember $member): array
    {
        $names = $this->within($member->user, $member->company_id, fn (): array => $member->user->roles()->pluck('name')->all());

        return array_values(array_filter(AccessRole::cases(), fn (AccessRole $role): bool => in_array($role->value, $names, true)));
    }

    /**
     * Runs the callback with the role package set to this company, then puts everything back.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function within(User $user, int $companyId, Closure $callback): mixed
    {
        $previous = getPermissionsTeamId();
        $forget = fn (): User => $user->unsetRelation('roles')->unsetRelation('permissions');

        setPermissionsTeamId($companyId);
        $forget();

        try {
            return $callback();
        } finally {
            setPermissionsTeamId($previous);
            $forget();
        }
    }
}
