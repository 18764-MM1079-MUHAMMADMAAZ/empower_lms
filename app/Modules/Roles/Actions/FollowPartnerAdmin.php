<?php

namespace App\Modules\Roles\Actions;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Roles\Enums\AccessRole;
use Illuminate\Support\Facades\DB;

/**
 * Makes everyone whom the Marketplace reports as admin of the practice a Practice Admin, and takes
 * the role back when the report ends. Only a change of the report counts: what an admin decided in
 * the LMS in the meantime stays.
 */
class FollowPartnerAdmin
{
    public function __construct(private readonly ChangeAccessRole $roles) {}

    public function handle(CompanyMember $member, MarketplaceIdentity $identity): void
    {
        $isAdmin = $this->isAdminAtPartner($identity);

        if ($isAdmin === null) {
            return;
        }

        DB::transaction(function () use ($member, $isAdmin): void {
            // Company before member, as everywhere.
            Company::query()->lockForUpdate()->findOrFail($member->company_id);
            $member = CompanyMember::query()->lockForUpdate()->findOrFail($member->id);
            $wasAdmin = $member->is_partner_admin;

            if ($wasAdmin === $isAdmin) {
                return;
            }

            $member->forceFill(['is_partner_admin' => $isAdmin])->save();

            if ($isAdmin) {
                $this->roles->grant($member, AccessRole::CompanyAdmin, by: null);
            } elseif ($wasAdmin === true) {
                $this->roles->revoke($member, AccessRole::CompanyAdmin, by: null);
            }
        });
    }

    /** Null when the Marketplace said nothing about it, which is not the same as no. */
    public function isAdminAtPartner(MarketplaceIdentity $identity): ?bool
    {
        if ($identity->practice === null) {
            return null;
        }

        if ($identity->isAdminOnRecord || $identity->partnerIsAdmin === true) {
            return true;
        }

        // CareCloud has no admin flag, the job decides. Its Office Manager runs the practice (decision D2).
        // At talkEHR only the flag counts, whatever the job is called.
        if ($identity->practice->partner === MarketplacePartner::CareCloud && $identity->partnerJobs() !== []) {
            return array_intersect(['admin', 'administrator', 'office manager', 'company manager'], $identity->partnerJobs()) !== [];
        }

        return $identity->partnerIsAdmin;
    }
}
