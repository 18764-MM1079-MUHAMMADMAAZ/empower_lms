<?php

namespace App\Modules\Companies\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\CompanyMember;
use Illuminate\Support\Facades\DB;

/** Ends one reason. The membership is active again only when no other reason is open. The caller authorizes. */
class LiftSuspension
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  User|null  $by  null when the system does it, for example after a Marketplace event */
    public function handle(CompanyMember $member, SuspensionReason $reason, ?User $by = null): CompanyMember
    {
        return DB::transaction(function () use ($member, $reason, $by): CompanyMember {
            $member = CompanyMember::query()->lockForUpdate()->findOrFail($member->id);

            $ended = $member->suspensions()->where('reason', $reason)->whereNull('ended_at')
                ->update(['ended_at' => now(), 'ended_by' => $by?->id]);

            if ($ended > 0) {
                $this->audit->record(AuditAction::MembershipSuspensionLifted, $member, $member->company_id, $by, before: ['reason' => $reason->value]);
            }

            if ($member->suspensions()->whereNull('ended_at')->doesntExist()) {
                $member->forceFill(['membership_status' => MembershipStatus::Active])->save();
            }

            return $member;
        });
    }
}
