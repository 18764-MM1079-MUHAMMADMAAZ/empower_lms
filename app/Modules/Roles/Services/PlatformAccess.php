<?php

namespace App\Modules\Roles\Services;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Models\PlatformAdmin;

/** Needs both: a grant in the LMS, and the Marketplace still calling the person Empower staff. */
class PlatformAccess
{
    public function isAdmin(User $user): bool
    {
        return $user->status === UserStatus::Active
            && PlatformAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')->exists()
            && $user->externalIdentities()->where('provider', ExternalIdentity::MARKETPLACE)->where('is_staff', true)->exists();
    }
}
