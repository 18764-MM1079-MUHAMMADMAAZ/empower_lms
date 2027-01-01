<?php

namespace App\Modules\Policies\Actions;

use App\Models\User;
use App\Modules\Badges\Services\NewAchievements;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Models\PolicyAcceptance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records that someone has read a policy. The first confirmation of a version stays, with its date. */
class AcceptPolicy
{
    public function __construct(private readonly NewAchievements $achievements) {}

    /**
     * @param  int  $number  of the version that was on their screen
     *
     * @throws ValidationException
     */
    public function handle(User $user, Company $company, int $policyId, int $number): void
    {
        DB::transaction(function () use ($user, $company, $policyId, $number): void {
            $member = CompanyMember::query()->where('company_id', $company->id)->where('user_id', $user->id)->where('membership_status', MembershipStatus::Active)->lockForUpdate()->firstOrFail();
            $policy = Policy::query()->inForceFor($company)->lockForUpdate()->findOrFail($policyId);

            if ($policy->current_version !== $number) {
                throw ValidationException::withMessages(['isRead' => 'This policy has just been changed. Read the new text below, then confirm it.']);
            }

            $version = $policy->current();

            if (PolicyAcceptance::query()->where('company_member_id', $member->id)->where('policy_version_id', $version->id)->doesntExist()) {
                $this->achievements->watch($user);
                (new PolicyAcceptance)->forceFill([
                    'policy_version_id' => $version->id, 'company_id' => $company->id, 'company_member_id' => $member->id, 'person_name' => $user->name, 'accepted_at' => now(),
                ])->save();
            }
        });
    }
}
