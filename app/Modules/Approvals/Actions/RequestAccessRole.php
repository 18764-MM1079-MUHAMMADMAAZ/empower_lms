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
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** A learner asks to become Practice Admin. They keep the access they have until someone approves. */
class RequestAccessRole
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly AuditLogger $audit,
    ) {}

    /** Null when there is nothing to ask for. Asking twice returns the request that is still waiting. */
    public function handle(CompanyMember $member, string $reason): ?RoleRequest
    {
        return DB::transaction(function () use ($member, $reason): ?RoleRequest {
            $company = Company::query()->lockForUpdate()->findOrFail($member->company_id);
            $role = AccessRole::CompanyAdmin->value;

            if (in_array(AccessRole::CompanyAdmin, $this->access->rolesOf($member), true)) {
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
            $this->audit->record(AuditAction::RoleRequested, $request, $company->id, $member->user, after: ['role' => $role]);

            $approvers = $this->access->membersWith($company->id, CompanyPermission::ManageRoles)->reject(fn (User $user): bool => $user->id === $member->user_id);

            // Without an admin in the practice, Empower decides.
            $approvers->isNotEmpty()
                ? Notification::send($approvers, new RoleRequestWaiting($company->name, 'company.approvals', $company->id))
                : Notification::send($this->platform->peopleWith(PlatformPermission::Approvals), new RoleRequestWaiting($company->name, 'platform.approvals'));

            return $request;
        });
    }
}
