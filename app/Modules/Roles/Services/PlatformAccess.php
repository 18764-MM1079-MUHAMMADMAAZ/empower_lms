<?php

namespace App\Modules\Roles\Services;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Models\PlatformAdmin;
use Illuminate\Support\Collection;

/** Needs both: a grant in the LMS, and the Marketplace still calling the person active Empower staff with LMS access. */
class PlatformAccess
{
    public function isAdmin(User $user): bool
    {
        return $user->status === UserStatus::Active
            && PlatformAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')->exists()
            && $user->externalIdentities()->where('provider', ExternalIdentity::MARKETPLACE)
                ->where('is_staff', true)->where('is_active', true)->where('lms_access', true)->exists();
    }

    /** @return Collection<int, User> */
    public function admins(): Collection
    {
        return User::query()
            ->whereIn('id', PlatformAdmin::query()->whereNull('revoked_at')->select('user_id'))
            ->get()
            ->filter(fn (User $user): bool => $this->isAdmin($user))
            ->values();
    }
}
