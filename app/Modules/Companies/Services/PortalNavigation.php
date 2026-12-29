<?php

namespace App\Modules\Companies\Services;

use App\Models\User;
use App\Modules\Companies\Enums\Portal;
use App\Modules\Companies\Models\Company;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;

/** What the menu shows. Hiding a link is a convenience; each page still checks access itself. */
class PortalNavigation
{
    private const array PLATFORM = [
        'platform.overview' => 'Platform overview',
        'platform.reports' => 'All reports',
        'platform.companies' => 'All companies',
        'platform.courses' => 'Global courses',
        'platform.rules' => 'Global course rules',
        'platform.categories' => 'Course categories',
        'platform.certificates' => 'Certificate designs',
        'platform.setups' => 'Account setups',
        'platform.events' => 'Marketplace events',
        'platform.reconciliation' => 'Marketplace comparison',
        'platform.approvals' => 'All role requests',
        'platform.audit' => 'Audit log',
        'platform.system' => 'System status',
    ];

    public function __construct(
        private readonly CompanyContext $context,
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly PeopleAccess $people,
        private readonly ReportAccess $reports,
    ) {}

    /** @return array{company: ?Company, canSwitch: bool, portals: array<string, list<array{route: string, label: string}>>} */
    public function for(User $user): array
    {
        $company = $this->context->current();
        // Certificates, history and profile stay when access to a practice has ended.
        $learner = [
            'dashboard' => $company === null ? null : 'My training',
            'certificates' => 'My certificates',
            'history' => 'Training history',
            'access' => $company === null ? null : 'My access',
        ];

        return [
            'company' => $company,
            'canSwitch' => $this->context->availableTo($user)->count() > 1,
            'portals' => array_filter([
                Portal::Learner->value => $this->links($learner),
                Portal::Practice->value => $company === null ? [] : $this->links($this->practice($user, $company)),
                Portal::Platform->value => $this->platform->isAdmin($user) ? $this->links(self::PLATFORM) : [],
            ]),
        ];
    }

    /** @return array<string, ?string> */
    private function practice(User $user, Company $company): array
    {
        $may = fn (CompanyPermission $permission): bool => $this->access->allows($user, $company->id, $permission);
        [$reports, $members, $courses] = [$this->reports->kinds($user, $company->id) !== [], $may(CompanyPermission::ManageMembers), $may(CompanyPermission::ManageCourses)];

        return [
            'company.overview' => $reports ? 'Practice overview' : null,
            'company.reports' => $reports ? 'Reports' : null,
            'company.people' => $this->people->seesAny($user, $company->id) ? 'People' : null,
            'company.invitations' => $members ? 'Invitations' : null,
            'company.groups' => $members ? 'Groups' : null,
            'company.enrollments' => $may(CompanyPermission::ManageEnrollments) ? 'Enrollments' : null,
            'company.approvals' => $may(CompanyPermission::ManageRoles) ? 'Role requests' : null,
            'company.courses' => $courses ? 'Courses' : null,
            'company.rules' => $courses ? 'Course rules' : null,
        ];
    }

    /**
     * @param  array<string, ?string>  $labels
     * @return list<array{route: string, label: string}>
     */
    private function links(array $labels): array
    {
        return array_map(fn (string $route, string $label): array => ['route' => $route, 'label' => $label], array_keys(array_filter($labels)), array_values(array_filter($labels)));
    }
}
