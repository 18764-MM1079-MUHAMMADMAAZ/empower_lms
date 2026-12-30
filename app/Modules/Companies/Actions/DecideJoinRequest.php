<?php

namespace App\Modules\Companies\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\JoinRequest;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Approving sends the person an invitation that only they can use. */
class DecideJoinRequest
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly InviteMember $invite,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function approve(JoinRequest $request, User $by): void
    {
        $this->decide($request, $by, JoinRequestStatus::Approved);
    }

    /** @throws AuthorizationException */
    public function decline(JoinRequest $request, User $by): void
    {
        $this->decide($request, $by, JoinRequestStatus::Declined);
    }

    private function decide(JoinRequest $request, User $by, JoinRequestStatus $decision): void
    {
        if (! $this->access->allows($by, $request->company_id, CompanyPermission::ManageMembers) && ! $this->platform->allows($by, PlatformPermission::Setups)) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($request, $by, $decision): void {
            Company::query()->lockForUpdate()->findOrFail($request->company_id);
            $request = JoinRequest::query()->lockForUpdate()->findOrFail($request->id);

            // A colleague was quicker.
            if ($request->status !== JoinRequestStatus::Open) {
                return;
            }

            $request->forceFill(['status' => $decision, 'decided_by' => $by->id, 'decided_at' => now()])->save();
            $this->audit->record($decision === JoinRequestStatus::Approved ? AuditAction::JoinRequestApproved : AuditAction::JoinRequestDeclined, $request, $request->company_id, $by);

            if ($decision === JoinRequestStatus::Approved) {
                $this->invite->answer($request, $by);
            }
        });
    }
}
