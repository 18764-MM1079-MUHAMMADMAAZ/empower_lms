<?php

namespace App\Modules\Roles\Data;

use App\Modules\Roles\Enums\CompanyPermission;

/** One role on the pages of platform admins. */
final readonly class RoleEntry
{
    /** @param  list<string>  $permissions  names, as stored */
    public function __construct(public string $name, public string $label, public string $description, public array $permissions, public int $people) {}

    public function allows(CompanyPermission $permission): bool
    {
        return in_array($permission->value, $this->permissions, true);
    }
}
