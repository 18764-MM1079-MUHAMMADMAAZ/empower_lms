<?php

namespace App\Modules\Companies\Policies;

use App\Models\User;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\Response;

/** Refusals look like "not found", so nobody learns that a record of another company exists. */
class CompanyMemberPolicy
{
    public function __construct(private readonly CompanyAccess $access) {}

    public function view(User $user, CompanyMember $member): Response
    {
        return $this->access->allows($user, $member->company_id, CompanyPermission::ViewMembers)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
