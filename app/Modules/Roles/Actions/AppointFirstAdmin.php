<?php

namespace App\Modules\Roles\Actions;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Roles\Enums\AccessRole;
use Illuminate\Support\Facades\DB;

/**
 * Makes the first person who is admin at the partner the Company Admin. A company gets one admin
 * this way, ever: when that admin is removed later, the next person to sign in does not inherit it.
 */
class AppointFirstAdmin
{
    public function __construct(private readonly ChangeAccessRole $roles) {}

    public function handle(CompanyMember $member, MarketplaceIdentity $identity): bool
    {
        if (! $this->isAdminAtPartner($identity)) {
            return false;
        }

        return DB::transaction(function () use ($member): bool {
            $company = Company::query()->lockForUpdate()->findOrFail($member->company_id);

            if ($company->initial_admin_assigned_at !== null) {
                return false;
            }

            // Also marks the company as having had its first admin.
            $this->roles->grant($member, AccessRole::CompanyAdmin, by: null);

            return true;
        });
    }

    public function isAdminAtPartner(MarketplaceIdentity $identity): bool
    {
        if ($identity->practice === null) {
            return false;
        }

        $adminJobs = ['admin', 'administrator'];

        // CareCloud has no admin flag: its Office Manager is the practice admin (decision D2).
        // At talkEHR an Office Manager is an ordinary job.
        if ($identity->practice->partner === MarketplacePartner::CareCloud) {
            $adminJobs[] = 'office manager';
        }

        return $identity->partnerIsAdmin === true
            || $identity->isAdminOnRecord
            || array_intersect($adminJobs, $identity->partnerJobs()) !== [];
    }
}
