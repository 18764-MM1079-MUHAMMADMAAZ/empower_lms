<?php

namespace App\Modules\Approvals\Actions;

use App\Models\User;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Approvals\Notifications\RoleRequestWaiting;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Roles\Actions\AppointFirstAdmin;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/** Asks for a higher access role. The member keeps the access they have until someone approves. */
class RequestAccessRole
{
    /** What can be asked for. Other roles are given by a Company Admin. */
    public const ROLES = [AccessRole::CompanyAdmin, AccessRole::OfficeManager];

    public function __construct(
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly AppointFirstAdmin $firstAdmin,
        private readonly AuditLogger $audit,
    ) {}

    /** Null when there is nothing to ask for. Asking twice returns the request that is still waiting. */
    public function handle(CompanyMember $member, AccessRole $role, string $reason): ?RoleRequest
    {
        if (! in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('This role cannot be requested.');
        }

        return DB::transaction(function () use ($member, $role, $reason): ?RoleRequest {
            $company = Company::query()->lockForUpdate()->findOrFail($member->company_id);
            $held = $this->access->rolesOf($member);

            // A Company Admin can already do everything in the practice.
            if (in_array($role, $held, true) || in_array(AccessRole::CompanyAdmin, $held, true)) {
                return null;
            }

            $waiting = RoleRequest::query()->where('company_member_id', $member->id)->where('role', $role)->where('status', RoleRequestStatus::Pending)->first();

            if ($waiting !== null) {
                return $waiting;
            }

            $request = (new RoleRequest)->forceFill([
                'company_id' => $company->id,
                'company_member_id' => $member->id,
                'role' => $role,
                'status' => RoleRequestStatus::Pending,
                'reason' => $reason,
                'requested_at' => now(),
            ]);
            $request->save();
            $this->audit->record(AuditAction::RoleRequested, $request, $company->id, $member->user, after: ['role' => $role->value]);

            $approvers = $this->access->membersWith($company->id, CompanyPermission::ManageRoles)->reject(fn (User $user): bool => $user->id === $member->user_id);

            // Without an admin in the practice, Empower decides.
            $approvers->isNotEmpty()
                ? Notification::send($approvers, new RoleRequestWaiting($company->name, 'company.approvals', $company->id))
                : Notification::send($this->platform->admins(), new RoleRequestWaiting($company->name, 'platform.approvals'));

            return $request;
        });
    }

    /** What a new member's job calls for, when the first-admin rule did not already settle it. */
    public function forNewMember(CompanyMember $member, MarketplaceIdentity $identity, string $trainingRole): ?RoleRequest
    {
        return match (true) {
            $this->firstAdmin->isAdminAtPartner($identity) => $this->handle($member, AccessRole::CompanyAdmin, 'Sent automatically: '.$identity->practice->partner->label().' reports this person as an admin of the practice.'),
            $trainingRole === TrainingRoleKey::OfficeManager->value => $this->handle($member, AccessRole::OfficeManager, 'Sent automatically: this person joined as Office Manager.'),
            default => null,
        };
    }
}
