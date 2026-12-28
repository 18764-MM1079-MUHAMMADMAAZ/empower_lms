<?php

namespace Database\Seeders;

use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Brings the access roles in line with the AccessRole enum, which decides what each may do. */
class AccessRoleSeeder extends Seeder
{
    public function run(PermissionRegistrar $registrar): void
    {
        $registrar->forgetCachedPermissions();

        foreach (CompanyPermission::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (AccessRole::cases() as $role) {
            // No company: the same role definitions serve all of them.
            Role::query()->firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'company_id' => null])
                ->syncPermissions(array_column($role->permissions(), 'value'));
        }

        $registrar->forgetCachedPermissions();
    }
}
