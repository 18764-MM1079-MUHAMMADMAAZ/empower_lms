<?php

namespace App\Modules\Roles\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ChangePlatformAdmin
{
    public function __construct(private readonly PlatformAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @param  User|null  $by  null only from the server console
     *
     * @throws AuthorizationException
     */
    public function grant(User $user, ?User $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $this->authorize($user, $by);

            if (PlatformAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')->exists()) {
                return;
            }

            PlatformAdmin::query()->create(['user_id' => $user->id, 'granted_by' => $by?->id, 'granted_at' => now()]);
            $this->audit->record(AuditAction::PlatformAdminGranted, $user, actor: $by);
        });
    }

    /** @throws AuthorizationException */
    public function revoke(User $user, ?User $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $this->authorize($user, $by);

            $ended = PlatformAdmin::query()->where('user_id', $user->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoked_by' => $by?->id]);

            if ($ended > 0) {
                $this->audit->record(AuditAction::PlatformAdminRevoked, $user, actor: $by);
            }
        });
    }

    /** @throws AuthorizationException */
    private function authorize(User $user, ?User $by): void
    {
        // One change at a time, so that two admins cannot remove each other and leave nobody.
        PlatformAdmin::query()->whereNull('revoked_at')->orderBy('id')->lockForUpdate()->get();
        User::query()->lockForUpdate()->findOrFail($user->id);

        if ($by !== null && ($by->id === $user->id || ! $this->access->isAdmin($by))) {
            throw new AuthorizationException('You cannot change platform admins.');
        }
    }
}
