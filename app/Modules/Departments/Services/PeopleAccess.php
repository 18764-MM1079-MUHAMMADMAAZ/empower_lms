<?php

namespace App\Modules\Departments\Services;

use App\Models\User;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Whose records someone may see: everyone of the practice, or only the departments they manage. */
class PeopleAccess
{
    public function __construct(private readonly CompanyAccess $access, private readonly DepartmentTree $tree) {}

    public function seesAny(User $user, int $companyId): bool
    {
        return $this->access->allows($user, $companyId, CompanyPermission::ViewMembers) || $this->managedDepartments($user, $companyId) !== [];
    }

    /** @return Builder<CompanyMember> the members of this company whom the user may see; nobody without a right */
    public function visible(User $user, int $companyId): Builder
    {
        $members = CompanyMember::query()->where('company_members.company_id', $companyId);

        if ($this->access->allows($user, $companyId, CompanyPermission::ViewMembers)) {
            return $members;
        }

        return $members->whereIn('company_members.id', DB::table('department_members')->select('company_member_id')
            ->whereIn('department_id', $this->managedDepartments($user, $companyId)));
    }

    /** @return Builder<CompanyMember> whose training results the user may see in reports */
    public function reportable(User $user, int $companyId): Builder
    {
        return $this->access->allows($user, $companyId, CompanyPermission::ViewReports)
            ? CompanyMember::query()->where('company_members.company_id', $companyId)
            : $this->visible($user, $companyId);
    }

    /** @return list<int> with the departments below them */
    public function managedDepartments(User $user, int $companyId): array
    {
        if (! $this->access->isActiveMember($user, $companyId)) {
            return [];
        }

        $own = DB::table('department_managers')->join('company_members', 'company_members.id', '=', 'department_managers.company_member_id')
            ->where('department_managers.company_id', $companyId)->where('company_members.user_id', $user->id)->pluck('department_id')->all();

        return $own === [] ? [] : $this->tree->withBelow($companyId, $own);
    }
}
