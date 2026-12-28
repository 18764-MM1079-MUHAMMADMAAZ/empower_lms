<?php

namespace App\Modules\Courses\Services;

use App\Models\User;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;

/** Who may change a course: platform admins the global ones, a Company Admin those of the own practice. */
class CourseAccess
{
    public function __construct(private readonly CompanyAccess $companies, private readonly PlatformAccess $platform) {}

    public function canManage(User $user, ?int $ownerCompanyId): bool
    {
        return $ownerCompanyId === null
            ? $this->platform->isAdmin($user)
            : $this->companies->allows($user, $ownerCompanyId, CompanyPermission::ManageCourses);
    }

    /** @throws AuthorizationException */
    public function authorize(User $user, ?int $ownerCompanyId): void
    {
        if (! $this->canManage($user, $ownerCompanyId)) {
            throw new AuthorizationException('You cannot change this course.');
        }
    }
}
