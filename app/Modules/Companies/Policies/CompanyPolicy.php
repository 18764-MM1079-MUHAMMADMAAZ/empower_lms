<?php

namespace App\Modules\Companies\Policies;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;

class CompanyPolicy
{
    public function __construct(private readonly CompanyAccess $access) {}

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
