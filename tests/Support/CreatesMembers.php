<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Actions\ChangePlatformAdmin;
use App\Modules\Roles\Actions\ManageSubAdmin;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\PlatformPermission;

/** Needs ReferenceDataSeeder. */
trait CreatesMembers
{
    protected function member(Company $company, ?AccessRole $role = null, ?User $user = null): CompanyMember
    {
        $member = CompanyMember::factory()->for($company)->for($user ?? User::factory()->create())->create();

        if ($role !== null) {
            app(ChangeAccessRole::class)->grant($member, $role, by: null);
        }

        return $member;
    }

    protected function platformAdmin(bool $isStaff = true): User
    {
        $user = User::factory()->create();
        ExternalIdentity::factory()->for($user)->create(['is_staff' => $isStaff]);
        app(ChangePlatformAdmin::class)->grant($user);

        return $user;
    }

    protected function subAdmin(PlatformPermission ...$permissions): User
    {
        $user = User::factory()->create();
        ExternalIdentity::factory()->for($user)->create(['is_staff' => true]);
        app(ManageSubAdmin::class)->add($user, array_column($permissions, 'value'), $this->platformAdmin());

        return $user;
    }
}
