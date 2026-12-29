<?php

namespace App\Modules\Courses\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Entitlements\Services\AccessDecision;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;

/** Who may change a course: platform admins the global ones, a Practice Admin those of the own practice. */
class CourseAccess
{
    public function __construct(
        private readonly CompanyAccess $companies,
        private readonly PlatformAccess $platform,
        private readonly AccessDecision $decision,
    ) {}

    public function canManage(User $user, ?int $ownerCompanyId): bool
    {
        return $ownerCompanyId === null
            ? $this->platform->isAdmin($user)
            : $this->companies->allows($user, $ownerCompanyId, CompanyPermission::ManageCourses);
    }

    /**
     * Who may see the content without learning: platform admins the global courses; a Practice Admin
     * those of the open practice, and the global ones that this practice can use now.
     */
    public function canPreview(User $user, Course $course, ?Company $openCompany): bool
    {
        if ($course->isGlobal() && $this->platform->isAdmin($user)) {
            return true;
        }

        if ($openCompany === null || ! $this->canManage($user, $openCompany->id)) {
            return false;
        }

        if (! $course->isGlobal()) {
            return $course->owner_company_id === $openCompany->id;
        }

        return $this->decision->for($user, $openCompany)->isAllowed()
            && Course::query()->availableTo($openCompany)->whereKey($course->id)->exists();
    }

    /** @throws AuthorizationException */
    public function authorize(User $user, ?int $ownerCompanyId): void
    {
        if (! $this->canManage($user, $ownerCompanyId)) {
            throw new AuthorizationException('You cannot change this course.');
        }
    }
}
