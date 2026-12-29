<?php

namespace App\Modules\Companies\Services;

use App\Models\User;
use App\Modules\Companies\Enums\Portal;
use App\Modules\Companies\Models\Company;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Policies\Models\Policy;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;

/** What the menu shows. Hiding a link is a convenience; each page still checks access itself. */
class PortalNavigation
{
    private const array PLATFORM = [
        'Platform' => ['platform.overview' => 'Platform overview', 'platform.reports' => 'All reports', 'platform.companies' => 'All companies'],
        'Global training' => ['platform.courses' => 'Global courses', 'platform.paths' => 'Global learning paths', 'platform.sessions' => 'Global sessions', 'platform.rules' => 'Global course rules', 'platform.policies' => 'Global policies', 'platform.categories' => 'Course categories', 'platform.certificates' => 'Certificate designs', 'platform.banners' => 'Banners'],
        'Access' => ['platform.roles' => 'Roles', 'platform.permissions' => 'Permissions'],
        'Requests' => ['platform.setups' => 'Account setups', 'platform.approvals' => 'All role requests'],
        'Marketplace' => ['platform.events' => 'Marketplace events', 'platform.reconciliation' => 'Marketplace comparison'],
        'System' => ['platform.import' => 'Data import', 'platform.system' => 'System status', 'platform.audit' => 'Audit log'],
    ];

    /** Pages without a link of their own, and the link they belong to. */
    private const array BELONGS_TO = [
        'training' => 'dashboard',
        'training.lesson' => 'dashboard',
        'company.person' => 'company.people',
        'company.bulk-upload' => 'company.enrollments',
        'company.course' => 'company.courses',
        'company.course.preview' => 'company.courses',
        'policy' => 'policies',
        'company.policy' => 'company.policies',
        'platform.policy' => 'platform.policies',
        'company.session' => 'company.sessions',
        'platform.session' => 'platform.sessions',
        'company.path' => 'company.paths',
        'platform.path' => 'platform.paths',
        'platform.company' => 'platform.companies',
        'platform.role' => 'platform.roles',
        'platform.course' => 'platform.courses',
        'platform.course.preview' => 'platform.courses',
        'platform.certificate' => 'platform.certificates',
    ];

    public function __construct(
        private readonly CompanyContext $context,
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly PeopleAccess $people,
        private readonly ReportAccess $reports,
    ) {}

    /** @return array{company: ?Company, canSwitch: bool, portals: list<Portal>, groups: array<string, array<string, string>>} groups: links by route, under their headings */
    public function for(User $user): array
    {
        $company = $this->context->current();
        // Certificates and history stay when access to a practice has ended.
        $learner = ['My learning' => array_filter([
            'dashboard' => $company === null ? null : 'My training',
            'policies' => $company !== null && Policy::query()->inForceFor($company)->exists() ? 'Policies' : null,
            'certificates' => 'My certificates',
            'history' => 'Training history',
            'access' => $company === null ? null : 'My access',
        ])];
        $practice = $company === null ? [] : $this->practice($user, $company);
        $platform = $this->platform->isAdmin($user) ? self::PLATFORM : [];

        return [
            'company' => $company,
            'canSwitch' => $this->context->availableTo($user)->count() > 1,
            'portals' => [Portal::Learner, ...($practice === [] ? [] : [Portal::Practice]), ...($platform === [] ? [] : [Portal::Platform])],
            // Empower staff without a practice do not come here to learn.
            'groups' => $company === null ? [...$platform, ...$learner] : [...$learner, ...$practice, ...$platform],
        ];
    }

    public static function linkOf(?string $route): ?string
    {
        return self::BELONGS_TO[$route] ?? $route;
    }

    /** @return array<string, array<string, string>> */
    private function practice(User $user, Company $company): array
    {
        $may = fn (CompanyPermission $permission): bool => $this->access->allows($user, $company->id, $permission);
        [$reports, $members, $courses] = [$this->reports->kinds($user, $company->id) !== [], $may(CompanyPermission::ManageMembers), $may(CompanyPermission::ManageCourses)];

        return array_filter(array_map(array_filter(...), [
            'Practice' => [
                'company.overview' => $reports ? 'Practice overview' : null,
                'company.reports' => $reports ? 'Reports' : null,
                'company.logo' => $members ? 'Practice logo' : null,
            ],
            'Staff' => [
                'company.people' => $this->people->seesAny($user, $company->id) ? 'People' : null,
                'company.groups' => $members ? 'Groups' : null,
                'company.invitations' => $members ? 'Invitations' : null,
                'company.approvals' => $may(CompanyPermission::ManageRoles) ? 'Role requests' : null,
            ],
            'Practice training' => [
                'company.enrollments' => $may(CompanyPermission::ManageEnrollments) ? 'Enrollments' : null,
                'company.courses' => $courses ? 'Courses' : null,
                'company.paths' => $courses ? 'Learning paths' : null,
                'company.sessions' => $courses ? 'Sessions' : null,
                'company.rules' => $courses ? 'Course rules' : null,
                'company.policies' => $courses ? 'Practice policies' : null,
            ],
        ]));
    }
}
