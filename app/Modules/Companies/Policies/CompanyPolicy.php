<?php

namespace App\Modules\Companies\Policies;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;

class CompanyPolicy
{
    public function __construct(private readonly CompanyAccess $access, private readonly PeopleAccess $people) {}

    /** Everyone, or only the people of the departments they manage: PeopleAccess::visible() decides who. */
    public function viewSomeMembers(User $user, Company $company): bool
    {
        return $this->people->seesAny($user, $company->id);
    }

    public function viewMembers(User $user, Company $company): bool
    {
        return $this->access->allows($user, $company->id, CompanyPermission::ViewMembers);
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $this->access->allows($user, $company->id, CompanyPermission::ManageMembers);
    }

    public function manageRoles(User $user, Company $company): bool
    {
        return $this->access->allows($user, $company->id, CompanyPermission::ManageRoles);
    }

    public function manageEnrollments(User $user, Company $company): bool
    {
        return $this->access->allows($user, $company->id, CompanyPermission::ManageEnrollments);
    }

    public function manageCourses(User $user, Company $company): bool
    {
        return $this->access->allows($user, $company->id, CompanyPermission::ManageCourses);
    }
}
