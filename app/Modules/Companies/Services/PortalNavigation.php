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
    /** Only for Super Admins. The rest of the Platform menu comes from PlatformPermission. */
    private const array ACCESS = ['platform.sub-admins' => 'Sub-admins', 'platform.roles' => 'Roles', 'platform.permissions' => 'Permissions'];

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
        'platform.sub-admin' => 'platform.sub-admins',
        'platform.sub-admin.new' => 'platform.sub-admins',
        'platform.course' => 'platform.courses',
        'platform.course.preview' => 'platform.courses',
        'platform.certificate' => 'platform.certificates',
        'platform.certificate.background' => 'platform.certificates',
        'platform.import.tool' => 'platform.import',
    ];

    public function __construct(
        private readonly CompanyContext $context,
        private readonly CompanyAccess $access,
        private readonly PlatformAccess $platform,
        private readonly PeopleAccess $people,
        private readonly ReportAccess $reports,
    ) {}

    /**
     * The first entry of someone's menu: the way back from pages that belong to none, such as the profile.
     *
     * @return array{string, string} address and name
     */
    public function start(User $user): array
    {
        $links = array_merge(...array_values($this->for($user)['groups']));
        $route = array_key_first($links);

        return [route($route), $links[$route]];
    }

    /** @return array{company: ?Company, canSwitch: bool, portals: list<Portal>, groups: array<string, array<string, string>>} groups: links by route, under their headings */
    public function for(User $user): array
    {
        $company = $this->context->current();
        // Certificates, badges, points and history stay when access to a practice has ended.
        $learner = ['My learning' => array_filter([
            'dashboard' => $company === null ? null : 'My training',
            'policies' => $company !== null && Policy::query()->inForceFor($company)->exists() ? 'Policies' : null,
            'certificates' => 'My certificates',
            'badges' => 'My badges',
            'levels' => 'My level',
            'history' => 'Training history',
            'access' => $company === null ? null : 'My access',
        ])];
        $practice = $company === null ? [] : $this->practice($user, $company);
        $platform = $this->platform($user);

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
    private function platform(User $user): array
    {
        $groups = [];

        foreach ($this->platform->permissions($user) as $permission) {
            $groups[$permission->group()][$permission->route()] = $permission->label();
        }

        return $this->platform->isAdmin($user) ? [...array_slice($groups, 0, 2), 'Access' => self::ACCESS, ...array_slice($groups, 2)] : $groups;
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
