<?php

namespace App\Modules\Entitlements\Services;

use App\Models\User;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Entitlements\Enums\LearningAccess;
use App\Modules\Identity\Enums\UserStatus;

/**
 * "May this user learn in this company now?" Every course page, download and learning job asks here
 * each time; the answer is never stored. It covers training only: people keep their certificates,
 * and managers keep seeing records, after access ends.
 */
class AccessDecision
{
    public function for(User $user, Company $company): LearningAccess
    {
        // Read again: the objects may have been loaded before something changed.
        $member = CompanyMember::query()->with(['user', 'company'])
            ->where('user_id', $user->id)->where('company_id', $company->id)->first();

        return match (true) {
            $member === null => LearningAccess::NotAMember,
            $member->user->status !== UserStatus::Active => LearningAccess::UserBlocked,
            $member->company->status !== CompanyStatus::Active => LearningAccess::CompanySuspended,
            ! $member->isActive() => LearningAccess::MembershipSuspended,
            $member->company->entitlements()->effective()->doesntExist() => LearningAccess::NoEntitlement,
            default => LearningAccess::Allowed,
        };
    }
}
