<?php

namespace App\Modules\Roles\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Models\SubAdmin;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Only Super Admins decide who is a sub-admin and what they may open. */
class ManageSubAdmin
{
    public function __construct(
        private readonly PlatformAccess $access,
        private readonly RoleDirectory $roles,
        private readonly RegisterStaff $register,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<mixed>  $permissions  values of PlatformPermission
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function add(User $user, array $permissions, User $by): SubAdmin
    {
        return DB::transaction(function () use ($user, $permissions, $by): SubAdmin {
            $this->authorize($by);
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $this->roles->possibleSubAdmins()->whereKey($user->id)->exists()) {
                throw ValidationException::withMessages(['person' => 'This person cannot become a sub-admin now. Search again.']);
            }

            return $this->grant($user, $permissions, $by);
        });
    }

    /**
     * For someone who has never signed in to the LMS.
     *
     * @param  array<mixed>  $permissions  values of PlatformPermission
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function addByMarketplaceId(string $marketplaceUserId, string $name, string $email, array $permissions, User $by): SubAdmin
    {
        return DB::transaction(function () use ($marketplaceUserId, $name, $email, $permissions, $by): SubAdmin {
            $this->authorize($by);
            $identity = ExternalIdentity::query()->with('user')->where('provider', ExternalIdentity::MARKETPLACE)->where('external_user_id', $marketplaceUserId)->lockForUpdate()->first();

            if ($identity === null) {
                return $this->grant($this->register->handle($marketplaceUserId, $name, strtolower($email)), $permissions, $by);
            }

            // Added here before and never signed in since: they can be added again. The people of practices cannot.
            $isWaiting = $identity->user->status === UserStatus::Active && $identity->last_authenticated_at === null && $identity->user->memberships()->doesntExist() && ! $this->roles->hasGrant($identity->user);

            if (! $isWaiting && ! $this->roles->possibleSubAdmins()->whereKey($identity->user_id)->exists()) {
                throw ValidationException::withMessages(['marketplaceId' => 'This ID belongs to someone who cannot become a sub-admin: they are an admin already, or not Empower staff.']);
            }

            return $this->grant($identity->user, $permissions, $by);
        });
    }

    /**
     * @param  array<mixed>  $permissions  values of PlatformPermission
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function change(SubAdmin $subAdmin, array $permissions, User $by): void
    {
        DB::transaction(function () use ($subAdmin, $permissions, $by): void {
            $this->authorize($by);
            $subAdmin = SubAdmin::query()->with('user')->whereNull('revoked_at')->lockForUpdate()->findOrFail($subAdmin->id);
            [$before, $after] = [$subAdmin->permissions, $this->checked($permissions)];

            if ($before !== $after) {
                $subAdmin->update(['permissions' => $after]);
                $this->audit->record(AuditAction::SubAdminChanged, $subAdmin->user, actor: $by, before: ['permissions' => $before], after: ['permissions' => $after]);
            }
        });
    }

    /** @throws AuthorizationException */
    public function revoke(SubAdmin $subAdmin, User $by): void
    {
        DB::transaction(function () use ($subAdmin, $by): void {
            $this->authorize($by);
            $subAdmin = SubAdmin::query()->with('user')->lockForUpdate()->findOrFail($subAdmin->id);

            // A colleague was quicker.
            if ($subAdmin->revoked_at !== null) {
                return;
            }

            $subAdmin->update(['revoked_at' => now(), 'revoked_by' => $by->id]);
            $this->audit->record(AuditAction::SubAdminRevoked, $subAdmin->user, actor: $by, before: ['permissions' => $subAdmin->permissions]);
        });
    }

    /** @param  array<mixed>  $permissions */
    private function grant(User $user, array $permissions, User $by): SubAdmin
    {
        $subAdmin = SubAdmin::query()->create(['user_id' => $user->id, 'permissions' => $this->checked($permissions), 'granted_by' => $by->id, 'granted_at' => now()]);
        $this->audit->record(AuditAction::SubAdminGranted, $user, actor: $by, after: ['permissions' => $subAdmin->permissions]);

        return $subAdmin;
    }

    /**
     * @param  array<mixed>  $permissions
     * @return non-empty-list<string> known ones only, once each, in the order of the menu
     *
     * @throws ValidationException
     */
    private function checked(array $permissions): array
    {
        $known = array_column(PlatformPermission::cases(), 'value');

        if ($permissions === [] || array_filter($permissions, fn (mixed $value): bool => ! in_array($value, $known, true)) !== []) {
            throw ValidationException::withMessages(['chosen' => 'Choose at least one page.']);
        }

        return array_values(array_intersect($known, $permissions));
    }

    /** @throws AuthorizationException */
    private function authorize(User $by): void
    {
        // The same lock as ChangePlatformAdmin: a Super Admin who is being removed cannot still give rights.
        PlatformAdmin::query()->whereNull('revoked_at')->orderBy('id')->lockForUpdate()->get();

        if (! $this->access->isAdmin($by)) {
            throw new AuthorizationException('Only a Super Admin can change sub-admins.');
        }
    }
}
