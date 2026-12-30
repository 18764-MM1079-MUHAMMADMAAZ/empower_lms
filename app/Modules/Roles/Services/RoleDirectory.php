<?php

namespace App\Modules\Roles\Services;

use App\Models\User;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Data\RoleEntry;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Models\SubAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * The roles as they are stored, and who has them, for the pages of platform admins. It only reads: AccessRole decides
 * what exists, and AccessRoleSeeder writes that down on every deployment.
 */
class RoleDirectory
{
    /** Not a role of a practice: it has its own table, see PlatformAccess. */
    public const string SUPER_ADMIN = 'super_admin';

    /** @return Collection<string, RoleEntry> by name, the one with the most rights first */
    public function all(): Collection
    {
        $stored = Role::query()->whereNull('company_id')->with('permissions')->get()
            ->map(function (Role $role): RoleEntry {
                $known = AccessRole::tryFrom($role->name);

                return new RoleEntry($role->name, $known?->label() ?? str($role->name)->headline()->toString(), $known?->description() ?? '', $role->permissions->pluck('name')->all(), $this->members($role->name)->count());
            })->sortByDesc(fn (RoleEntry $role): int => count($role->permissions));

        return collect([new RoleEntry(self::SUPER_ADMIN, 'Super Admin', 'Looks after all practices, the global courses and the system. Only for Empower staff.', array_column(CompanyPermission::cases(), 'value'), $this->superAdmins()->count())])
            ->concat($stored)->keyBy('name');
    }

    /** @return Builder<CompanyMember> everyone with this role in a practice, also while their membership is suspended */
    public function members(string $role): Builder
    {
        // Every member is a learner without needing the role for it.
        return CompanyMember::query()->when($role !== AccessRole::Learner->value, fn (Builder $members) => $members
            ->whereExists(DB::table('model_has_roles as h')->join('roles as r', 'r.id', '=', 'h.role_id')->selectRaw('1')
                ->whereColumn('h.model_id', 'company_members.user_id')->whereColumn('h.company_id', 'company_members.company_id')
                ->where('h.model_type', (new User)->getMorphClass())->where('r.name', $role)));
    }

    /** @return Builder<CompanyMember> who can become Practice Admin: active, and not one in that practice yet */
    public function possiblePracticeAdmins(): Builder
    {
        return CompanyMember::query()->where('membership_status', MembershipStatus::Active)
            ->whereRelation('user', 'status', UserStatus::Active)
            ->whereNotIn('company_members.id', $this->members(AccessRole::CompanyAdmin->value)->select('company_members.id'));
    }

    /** @return Builder<User> who can become sub-admin: Empower staff, as PlatformAccess asks for, without any admin right yet */
    public function possibleSubAdmins(): Builder
    {
        return User::query()->where('status', UserStatus::Active)
            ->whereNotIn('id', $this->superAdmins()->select('user_id'))
            ->whereNotIn('id', $this->subAdmins()->select('user_id'))
            ->whereHas('externalIdentities', fn (Builder $identity) => $identity->where('provider', ExternalIdentity::MARKETPLACE)
                ->where('is_staff', true)->where('is_active', true)->where('lms_access', true));
    }

    /** @return Builder<PlatformAdmin> */
    public function superAdmins(): Builder
    {
        return PlatformAdmin::query()->whereNull('revoked_at');
    }

    /** @return Builder<SubAdmin> */
    public function subAdmins(): Builder
    {
        return SubAdmin::query()->whereNull('revoked_at');
    }

    public function hasGrant(User $user): bool
    {
        return $this->superAdmins()->where('user_id', $user->id)->exists() || $this->subAdmins()->where('user_id', $user->id)->exists();
    }
}
