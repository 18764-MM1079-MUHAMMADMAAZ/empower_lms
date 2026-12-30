<?php

namespace App\Modules\Approvals\Actions;

use App\Models\User;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Approvals\Models\RoleRequestApproval;
use App\Modules\Approvals\Notifications\RoleRequestDecided;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Decision, history and role change happen together or not at all. */
class DecideRoleRequest
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly ChangeAccessRole $roles,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function approve(RoleRequest $request, User $by, ?string $comments = null): void
    {
        $this->decide($request, $by, RoleRequestStatus::Approved, $comments);
    }

    /** @throws AuthorizationException */
    public function reject(RoleRequest $request, User $by, ?string $comments = null): void
    {
        $this->decide($request, $by, RoleRequestStatus::Rejected, $comments);
    }

    /**
     * Withdraws one's own request.
     *
     * @throws AuthorizationException
     */
    public function cancel(RoleRequest $request, User $by): void
    {
        $this->decide($request, $by, RoleRequestStatus::Cancelled, null);
    }

    private function decide(RoleRequest $request, User $by, RoleRequestStatus $decision, ?string $comments): void
    {
        DB::transaction(function () use ($request, $by, $decision, $comments): void {
            // Waits for a role change that is under way, so the approver's own role is current.
            Company::query()->lockForUpdate()->findOrFail($request->company_id);
            $request = RoleRequest::query()->with('member.user')->lockForUpdate()->findOrFail($request->id);
            $isOwn = $request->member->user_id === $by->id;

            $mayDecide = $decision === RoleRequestStatus::Cancelled
                ? $isOwn
                : ! $isOwn && ($this->access->allows($by, $request->company_id, CompanyPermission::ManageRoles) || $this->platform->allows($by, PlatformPermission::Approvals));

            if (! $mayDecide) {
                throw new AuthorizationException('You cannot decide this request.');
            }

            if ($request->status !== RoleRequestStatus::Pending) {
                throw ValidationException::withMessages(['request' => 'This request was already decided.']);
            }

            if ($decision === RoleRequestStatus::Approved) {
                if (! $request->member->isActive()) {
                    throw ValidationException::withMessages(['request' => 'This person is suspended. Lift the suspension first, or decline the request.']);
                }

                $this->roles->grant($request->member, AccessRole::from($request->role), $by);
            }

            $request->forceFill(['status' => $decision, 'decided_at' => now()])->save();
            (new RoleRequestApproval)->forceFill([
                'role_request_id' => $request->id,
                'approver_id' => $by->id,
                'decision' => $decision,
                'comments' => trim((string) $comments) ?: null,
            ])->save();

            $this->audit->record(match ($decision) {
                RoleRequestStatus::Approved => AuditAction::RoleRequestApproved,
                RoleRequestStatus::Rejected => AuditAction::RoleRequestRejected,
                default => AuditAction::RoleRequestCancelled,
            }, $request, $request->company_id, $by, after: ['role' => $request->role]);

            if ($decision !== RoleRequestStatus::Cancelled) {
                $request->member->user->notify(new RoleRequestDecided($request->company_id, $request->company->name, $request->roleLabel(), $decision === RoleRequestStatus::Approved));
            }
        });
    }
}
