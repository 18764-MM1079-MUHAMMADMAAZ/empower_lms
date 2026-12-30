<?php

namespace App\Modules\Roles\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Models\SubAdmin;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ChangePlatformAdmin
{
    public function __construct(private readonly PlatformAccess $access, private readonly AuditLogger $audit) {}

    /** Only from the server console. In the LMS nobody can make a Super Admin, not even another Super Admin. */
    public function grant(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->lock($user);

            if (PlatformAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')->exists()) {
                return;
            }

            PlatformAdmin::query()->create(['user_id' => $user->id, 'granted_at' => now()]);
            $this->audit->record(AuditAction::PlatformAdminGranted, $user);

            // Otherwise they would fall back to it unnoticed when they stop being a Super Admin.
            if (SubAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]) > 0) {
                $this->audit->record(AuditAction::SubAdminRevoked, $user);
            }
        });
    }

    /**
     * @param  User|null  $by  null only from the server console
     *
     * @throws AuthorizationException
     */
    public function revoke(User $user, ?User $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $this->lock($user);

            if ($by !== null && ($by->id === $user->id || ! $this->access->isAdmin($by))) {
                throw new AuthorizationException('You cannot change Super Admins.');
            }

            $ended = PlatformAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoked_by' => $by?->id]);

            if ($ended > 0) {
                $this->audit->record(AuditAction::PlatformAdminRevoked, $user, actor: $by);
            }
        });
    }

    private function lock(User $user): void
    {
        // One change at a time, so that two admins cannot remove each other and leave nobody.
        PlatformAdmin::query()->whereNull('revoked_at')->orderBy('id')->lockForUpdate()->get();
        User::query()->lockForUpdate()->findOrFail($user->id);
    }
}
