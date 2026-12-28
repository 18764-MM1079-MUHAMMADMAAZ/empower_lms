<?php

namespace App\Modules\Companies\Policies;

use App\Models\User;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Departments\Services\PeopleAccess;
use Illuminate\Auth\Access\Response;

/** Refusals look like "not found", so nobody learns that a record of another company exists. */
class CompanyMemberPolicy
{
    public function __construct(private readonly PeopleAccess $people) {}

    public function view(User $user, CompanyMember $member): Response
    {
        return $this->people->visible($user, $member->company_id)->whereKey($member->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
