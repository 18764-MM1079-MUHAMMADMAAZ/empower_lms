<?php

namespace App\Modules\Companies\Services;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;

/** What the menu shows. Hiding a link is a convenience; each page still checks access itself. */
class PortalNavigation
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly PeopleAccess $people,
        private readonly ReportAccess $reports,
    ) {}

    /** @return array{company: ?Company, canSwitch: bool, links: list<array{route: string, label: string}>} */
    public function for(User $user): array
    {
        $company = $this->context->current();
        $links = [];
        // These stay when access to a practice has ended.
        $own = [['route' => 'certificates', 'label' => 'My certificates'], ['route' => 'history', 'label' => 'Training history'], ['route' => 'profile', 'label' => 'Profile']];

        if ($company !== null) {
            $links = [['route' => 'dashboard', 'label' => 'My training'], ...$own];

            if ($this->reports->kinds($user, $company->id) !== []) {
                $links[] = ['route' => 'company.overview', 'label' => 'Practice overview'];
                $links[] = ['route' => 'company.reports', 'label' => 'Reports'];
            }

            if ($this->people->seesAny($user, $company->id)) {
                $links[] = ['route' => 'company.people', 'label' => 'People'];
            }

            if ($this->access->allows($user, $company->id, CompanyPermission::ManageMembers)) {
                $links[] = ['route' => 'company.invitations', 'label' => 'Invitations'];
                $links[] = ['route' => 'company.groups', 'label' => 'Groups'];
            }

            if ($this->access->allows($user, $company->id, CompanyPermission::ManageEnrollments)) {
                $links[] = ['route' => 'company.enrollments', 'label' => 'Enrollments'];
            }

            if ($this->access->allows($user, $company->id, CompanyPermission::ManageRoles)) {
                $links[] = ['route' => 'company.approvals', 'label' => 'Role requests'];
            }

            if ($this->access->allows($user, $company->id, CompanyPermission::ManageCourses)) {
                $links[] = ['route' => 'company.courses', 'label' => 'Courses'];
                $links[] = ['route' => 'company.rules', 'label' => 'Course rules'];
            }

            $links[] = ['route' => 'access', 'label' => 'My access'];
        }

        if ($company === null) {
            $links = $own;
        }

        if ($this->platform->isAdmin($user)) {
            $links[] = ['route' => 'platform.overview', 'label' => 'Platform overview'];
            $links[] = ['route' => 'platform.reports', 'label' => 'All reports'];
            $links[] = ['route' => 'platform.companies', 'label' => 'All companies'];
            $links[] = ['route' => 'platform.courses', 'label' => 'Global courses'];
            $links[] = ['route' => 'platform.rules', 'label' => 'Global course rules'];
            $links[] = ['route' => 'platform.categories', 'label' => 'Course categories'];
            $links[] = ['route' => 'platform.certificates', 'label' => 'Certificate designs'];
            $links[] = ['route' => 'platform.setups', 'label' => 'Account setups'];
            $links[] = ['route' => 'platform.events', 'label' => 'Marketplace events'];
            $links[] = ['route' => 'platform.reconciliation', 'label' => 'Marketplace comparison'];
            $links[] = ['route' => 'platform.approvals', 'label' => 'All role requests'];
            $links[] = ['route' => 'platform.audit', 'label' => 'Audit log'];
            $links[] = ['route' => 'platform.system', 'label' => 'System status'];
        }

        return ['company' => $company, 'canSwitch' => $this->context->availableTo($user)->count() > 1, 'links' => $links];
    }
}
