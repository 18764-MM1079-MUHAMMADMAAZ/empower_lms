<?php

namespace App\Modules\Courses\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Entitlements\Services\AccessDecision;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Who may change courses, and what is built on them: rules, paths, policies and sessions. What belongs to Empower needs
 * the permission for that part of the Platform pages; what belongs to a practice is for its Practice Admins.
 */
class CourseAccess
{
    public function __construct(
        private readonly CompanyAccess $companies,
        private readonly PlatformAccess $platform,
        private readonly AccessDecision $decision,
    ) {}

    /** @param  PlatformPermission  $part  what is asked for when nobody but Empower owns it */
    public function canManage(User $user, ?int $ownerCompanyId, PlatformPermission $part): bool
    {
        return $ownerCompanyId === null
            ? $this->platform->allows($user, $part)
            : $this->companies->allows($user, $ownerCompanyId, CompanyPermission::ManageCourses);
    }

    /**
     * Who may see the content without learning: whoever looks after the global courses, those; a Practice Admin
     * those of the open practice, and the global ones that this practice can use now.
     */
    public function canPreview(User $user, Course $course, ?Company $openCompany): bool
    {
        if ($course->isGlobal() && $this->platform->allows($user, PlatformPermission::Courses)) {
            return true;
        }

        if ($openCompany === null || ! $this->canManage($user, $openCompany->id, PlatformPermission::Courses)) {
            return false;
        }

        if (! $course->isGlobal()) {
            return $course->owner_company_id === $openCompany->id;
        }

        return $this->decision->for($user, $openCompany)->isAllowed()
            && Course::query()->availableTo($openCompany)->whereKey($course->id)->exists();
    }

    /** @throws AuthorizationException */
    public function authorize(User $user, ?int $ownerCompanyId, PlatformPermission $part): void
    {
        if (! $this->canManage($user, $ownerCompanyId, $part)) {
            throw new AuthorizationException('You cannot change this course.');
        }
    }
}
