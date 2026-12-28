<?php

namespace App\Modules\Companies\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\CompanyMember;
use Illuminate\Support\Facades\DB;

/** Suspends a membership for one reason. Repeating it changes nothing. The caller authorizes. */
class SuspendMembership
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  User|null  $by  null when the system does it, for example after a Marketplace event */
    public function handle(CompanyMember $member, SuspensionReason $reason, ?User $by = null): CompanyMember
    {
        return DB::transaction(function () use ($member, $reason, $by): CompanyMember {
            $member = CompanyMember::query()->lockForUpdate()->findOrFail($member->id);

            if ($member->suspensions()->where('reason', $reason)->whereNull('ended_at')->doesntExist()) {
                $member->suspensions()->create(['reason' => $reason, 'started_by' => $by?->id, 'started_at' => now()]);
                $this->audit->record(AuditAction::MembershipSuspended, $member, $member->company_id, $by, after: ['reason' => $reason->value]);
            }

            $member->forceFill(['membership_status' => MembershipStatus::Suspended])->save();

            return $member;
        });
    }
}
