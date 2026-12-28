<?php

namespace App\Modules\Departments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Departments\Enums\DepartmentStatus;
use App\Modules\Departments\Models\Cohort;
use App\Modules\Departments\Models\Department;
use App\Modules\Departments\Services\DepartmentTree;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps the departments and training groups of a company. Company managers do this; only someone who
 * may decide about roles appoints a department's manager, because that lets a person see others.
 */
class ManageGroups
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly DepartmentTree $tree,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  class-string<Department|Cohort>  $type */
    public function create(Company $company, string $type, string $name, ?int $parentId, User $by): Department|Cohort
    {
        return $this->locked($company->id, $by, CompanyPermission::ManageMembers, function () use ($company, $type, $name, $parentId, $by): Department|Cohort {
            $group = (new $type)->forceFill(['company_id' => $company->id]);
            $this->fill($group, $name, $parentId);
            $this->audit->record(AuditAction::GroupCreated, $group, $company->id, $by, after: ['name' => $group->name]);

            return $group;
        });
    }

    public function update(Department|Cohort $group, string $name, ?int $parentId, User $by): void
    {
        $this->locked($group->company_id, $by, CompanyPermission::ManageMembers, function () use ($group, $name, $parentId, $by): void {
            $group = $this->active($group);
            $fields = ['name' => null, 'parent_id' => null];
            $before = array_intersect_key($group->getAttributes(), $fields);
            $this->fill($group, $name, $parentId);
            $this->audit->record(AuditAction::GroupChanged, $group, $group->company_id, $by, $before, array_intersect_key($group->getAttributes(), $fields));
        });
    }

    /** It disappears from the lists; who was in it stays recorded. */
    public function archive(Department|Cohort $group, User $by): void
    {
        $this->locked($group->company_id, $by, CompanyPermission::ManageMembers, function () use ($group, $by): void {
            $group = $this->active($group);

            if ($group instanceof Department && $group->children()->where('status', DepartmentStatus::Active)->exists()) {
                throw ValidationException::withMessages(['group' => 'Archive or move the departments below this one first.']);
            }

            $group->forceFill(['status' => DepartmentStatus::Archived])->save();
            $this->audit->record(AuditAction::GroupArchived, $group, $group->company_id, $by);
        });
    }

    /** @param  list<int>  $memberIds */
    public function addMembers(Department|Cohort $group, array $memberIds, User $by): void
    {
        $this->locked($group->company_id, $by, CompanyPermission::ManageMembers, function () use ($group, $memberIds, $by): void {
            $group = $this->active($group);
            $ids = array_values(array_unique($memberIds));

            if ($ids === [] || $group->company->members()->whereKey($ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['people' => 'Choose people of this practice.']);
            }

            $added = $group->members()->syncWithoutDetaching(array_fill_keys($ids, ['company_id' => $group->company_id]))['attached'];

            if ($added !== []) {
                $this->audit->record(AuditAction::GroupMembersAdded, $group, $group->company_id, $by, after: ['members' => $added]);
            }
        });
    }

    public function removeMember(Department|Cohort $group, int $memberId, User $by): void
    {
        $this->locked($group->company_id, $by, CompanyPermission::ManageMembers, function () use ($group, $memberId, $by): void {
            if ($this->active($group)->members()->detach($memberId) > 0) {
                $this->audit->record(AuditAction::GroupMemberRemoved, $group, $group->company_id, $by, before: ['members' => [$memberId]]);
            }
        });
    }

    public function appoint(Department $department, int $memberId, User $by): void
    {
        $this->locked($department->company_id, $by, CompanyPermission::ManageRoles, function () use ($department, $memberId, $by): void {
            $department = $this->active($department);
            $member = $department->company->members()->findOrFail($memberId);

            if ($member->user_id === $by->id) {
                throw new AuthorizationException('You cannot change your own access.');
            }

            if (! $member->isActive()) {
                throw ValidationException::withMessages(['manager' => 'This person is suspended.']);
            }

            if ($department->managers()->syncWithoutDetaching([$member->id => ['company_id' => $department->company_id]])['attached'] !== []) {
                $this->audit->record(AuditAction::DepartmentManagerAppointed, $department, $department->company_id, $by, after: ['member' => $member->id]);
            }
        });
    }

    public function dismiss(Department $department, int $memberId, User $by): void
    {
        $this->locked($department->company_id, $by, CompanyPermission::ManageRoles, function () use ($department, $memberId, $by): void {
            if ($department->company->members()->findOrFail($memberId)->user_id === $by->id) {
                throw new AuthorizationException('You cannot change your own access.');
            }

            if ($department->managers()->detach($memberId) > 0) {
                $this->audit->record(AuditAction::DepartmentManagerDismissed, $department, $department->company_id, $by, before: ['member' => $memberId]);
            }
        });
    }

    /** @throws ValidationException */
    private function fill(Department|Cohort $group, string $name, ?int $parentId): void
    {
        $name = trim($name);

        if ($group instanceof Department) {
            if ($parentId !== null && $group->company->departments()->where('status', DepartmentStatus::Active)->whereKey($parentId)->doesntExist()) {
                throw ValidationException::withMessages(['parent' => 'Choose a department of this practice.']);
            }

            if ($group->exists && $parentId !== null && in_array($parentId, $this->tree->withBelow($group->company_id, [$group->id]), true)) {
                throw ValidationException::withMessages(['parent' => 'A department cannot be part of itself or of a department below it.']);
            }

            $group->forceFill(['parent_id' => $parentId]);
        }

        $twin = $group->newQuery()->where('company_id', $group->company_id)->where('status', DepartmentStatus::Active)->where('name', $name)->whereKeyNot($group->id ?? 0);

        if ($group instanceof Department) {
            $twin->where('parent_id', $parentId);
        }

        if ($twin->exists()) {
            throw ValidationException::withMessages(['name' => 'This name is already used.']);
        }

        $group->forceFill(['name' => $name])->save();
    }

    /**
     * @template T of Department|Cohort
     *
     * @param  T  $group
     * @return T read again under the lock
     */
    private function active(Department|Cohort $group): Department|Cohort
    {
        return $group->newQuery()->where('status', DepartmentStatus::Active)->findOrFail($group->id);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function locked(int $companyId, User $by, CompanyPermission $permission, Closure $change): mixed
    {
        return DB::transaction(function () use ($companyId, $by, $permission, $change): mixed {
            Company::query()->lockForUpdate()->findOrFail($companyId);

            if (! $this->access->allows($by, $companyId, $permission)) {
                throw new AuthorizationException('You cannot change the groups of this practice.');
            }

            return $change();
        });
    }
}
