<?php

namespace App\Modules\Departments\Services;

use App\Modules\Departments\Enums\DepartmentStatus;
use App\Modules\Departments\Models\Department;
use Illuminate\Support\Collection;

/** The active departments of one company with their place in the tree. */
class DepartmentTree
{
    /** @return Collection<int, array{department: Department, depth: int}> parents before their children, by name */
    public function of(int $companyId): Collection
    {
        $byParent = Department::query()->where('company_id', $companyId)->where('status', DepartmentStatus::Active)
            ->withCount('members')->orderBy('name')->orderBy('id')->get()->groupBy(fn (Department $department): int => $department->parent_id ?? 0);
        $list = collect();
        $add = function (int $parentId, int $depth) use (&$add, $byParent, $list): void {
            foreach ($byParent->get($parentId) ?? [] as $department) {
                $list->push(['department' => $department, 'depth' => $depth]);
                $add($department->id, $depth + 1);
            }
        };
        $add(0, 0);

        return $list;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int> these departments and everything below them, as far as they are active
     */
    public function withBelow(int $companyId, array $ids): array
    {
        $parents = Department::query()->where('company_id', $companyId)->where('status', DepartmentStatus::Active)->pluck('parent_id', 'id');
        $found = $parents->only($ids)->keys()->all();

        for ($next = $found; $next !== [];) {
            $next = $parents->filter(fn (?int $parent): bool => in_array($parent, $next, true))->keys()->diff($found)->values()->all();
            $found = [...$found, ...$next];
        }

        return $found;
    }
}
