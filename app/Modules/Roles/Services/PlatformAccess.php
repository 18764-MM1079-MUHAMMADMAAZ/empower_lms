<?php

namespace App\Modules\Roles\Services;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Models\SubAdmin;
use Illuminate\Support\Collection;

/**
 * Who may do what on the Platform pages. Super Admins may do everything, sub-admins what a Super Admin chose for them.
 * Both need a grant in the LMS, and the Marketplace still calling the person active Empower staff with LMS access.
 */
class PlatformAccess
{
    /** A Super Admin. Ask allows() for anything that a sub-admin can be given too. */
    public function isAdmin(User $user): bool
    {
        return PlatformAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')->exists() && $this->isConfirmed($user);
    }

    public function allows(User $user, PlatformPermission $permission): bool
    {
        return in_array($permission, $this->permissions($user), true);
    }

    /** @return list<PlatformPermission> in the order of the menu */
    public function permissions(User $user): array
    {
        if ($this->isAdmin($user)) {
            return PlatformPermission::cases();
        }

        $grant = SubAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')->first();

        return $grant !== null && $this->isConfirmed($user) ? $grant->allowed() : [];
    }

    /** The route of the first Platform page someone may open; null when there is none. */
    public function home(User $user): ?string
    {
        return ($this->permissions($user)[0] ?? null)?->route();
    }

    /** @return Collection<int, User> everyone who looks after this page, to tell them that something waits there */
    public function peopleWith(PlatformPermission $permission): Collection
    {
        return User::query()
            ->where(fn ($either) => $either->whereIn('id', PlatformAdmin::query()->whereNull('revoked_at')->select('user_id'))
                ->orWhereIn('id', SubAdmin::query()->whereNull('revoked_at')->select('user_id')))
            ->get()
            ->filter(fn (User $user): bool => $this->allows($user, $permission))
            ->values();
    }

    /** The grant alone is not enough. */
    public function isConfirmed(User $user): bool
    {
        return $user->status === UserStatus::Active
            && $user->externalIdentities()->where('provider', ExternalIdentity::MARKETPLACE)
                ->where('is_staff', true)->where('is_active', true)->where('lms_access', true)->exists();
    }
}
