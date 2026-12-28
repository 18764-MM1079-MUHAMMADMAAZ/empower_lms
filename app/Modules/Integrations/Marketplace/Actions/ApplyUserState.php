<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Actions\LiftSuspension;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Data\UserRecord;
use Illuminate\Support\Facades\DB;

/**
 * Takes over what the Marketplace says about a person. It opens and closes only the Marketplace's own
 * reasons, so a practice's or Empower's decision stays, and it never touches training records.
 */
class ApplyUserState
{
    public function __construct(private readonly SuspendMembership $suspend, private readonly LiftSuspension $lift, private readonly AuditLogger $audit) {}

    /** @return bool false when the LMS does not have this person */
    public function handle(UserRecord $record): bool
    {
        return DB::transaction(function () use ($record): bool {
            $external = ExternalIdentity::query()->with('user')->where('provider', ExternalIdentity::MARKETPLACE)->where('external_user_id', $record->id)->lockForUpdate()->first();

            if ($external === null) {
                return false;
            }

            if ($external->external_version !== null && $record->version <= $external->external_version) {
                return true;
            }

            foreach (CompanyMember::query()->where('user_id', $external->user_id)->orderBy('company_id')->get() as $member) {
                Company::query()->lockForUpdate()->findOrFail($member->company_id);
                $this->set($member, SuspensionReason::MarketplaceInactive, ! $record->isActive);
                // Someone whose account is off keeps this reason as it was: nothing is known about it.
                if ($record->isActive) {
                    $this->set($member, SuspensionReason::MarketplaceLmsBlocked, ! $record->hasLmsAccess);
                }
            }

            $external->forceFill([
                'external_version' => $record->version,
                'is_active' => $record->isActive,
                'lms_access' => $record->isActive ? $record->hasLmsAccess : $external->lms_access,
                'external_email' => $record->email ?? $external->external_email,
                // An account that is off is no longer staff. The next sign-in says so again.
                'is_staff' => $record->isActive && $external->is_staff,
            ])->save();
            $this->updateProfile($external, $record);

            return true;
        });
    }

    private function set(CompanyMember $member, SuspensionReason $reason, bool $applies): void
    {
        $isOpen = $member->suspensions()->where('reason', $reason)->whereNull('ended_at')->exists();

        if ($applies && ! $isOpen) {
            $this->suspend->handle($member, $reason);
        }

        if (! $applies && $isOpen) {
            $this->lift->handle($member, $reason);
        }
    }

    private function updateProfile(ExternalIdentity $external, UserRecord $record): void
    {
        $user = $external->user->fill(array_filter(['name' => $record->name, 'email' => $record->email]));
        $after = $user->getDirty();

        if ($after !== []) {
            $before = array_intersect_key($user->getOriginal(), $after);
            $user->save();
            $this->audit->record(AuditAction::UserProfileChanged, $user, before: $before, after: $after);
        }
    }
}
