<?php

namespace App\Modules\Roles\Enums;

use App\Modules\Companies\Services\PortalNavigation;
use Illuminate\Support\Str;

/**
 * One entry of the Platform menu, with all pages and actions behind it. A Super Admin has every one; a sub-admin has
 * those that a Super Admin chose. The value is the last part of the route name. The order is that of the menu.
 *
 * Roles, permissions and sub-admins are missing on purpose: they stay with Super Admins and cannot be given away.
 */
enum PlatformPermission: string
{
    case Overview = 'overview';
    case Reports = 'reports';
    case Companies = 'companies';
    case Courses = 'courses';
    case Paths = 'paths';
    case Sessions = 'sessions';
    case Rules = 'rules';
    case Policies = 'policies';
    case Categories = 'categories';
    case Certificates = 'certificates';
    case Banners = 'banners';
    case Setups = 'setups';
    case Approvals = 'approvals';
    case Events = 'events';
    case Reconciliation = 'reconciliation';
    case Import = 'import';
    case System = 'system';
    case Audit = 'audit';

    /** Null for a page that only Super Admins may open, which is also the answer for a page nobody thought of. */
    public static function ofRoute(?string $route): ?self
    {
        $link = (string) PortalNavigation::linkOf($route);

        return Str::startsWith($link, 'platform.') ? self::tryFrom(Str::after($link, 'platform.')) : null;
    }

    public function route(): string
    {
        return 'platform.'.$this->value;
    }

    /** The heading in the menu. */
    public function group(): string
    {
        return match ($this) {
            self::Overview, self::Reports, self::Companies => 'Platform',
            self::Courses, self::Paths, self::Sessions, self::Rules, self::Policies, self::Categories, self::Certificates, self::Banners => 'Global training',
            self::Setups, self::Approvals => 'Requests',
            self::Events, self::Reconciliation => 'Marketplace',
            self::Import, self::System, self::Audit => 'System',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Overview => 'Platform overview',
            self::Reports => 'All reports',
            self::Companies => 'All companies',
            self::Courses => 'Global courses',
            self::Paths => 'Global learning paths',
            self::Sessions => 'Global sessions',
            self::Rules => 'Global course rules',
            self::Policies => 'Global policies',
            self::Categories => 'Course categories',
            self::Certificates => 'Certificate designs',
            self::Banners => 'Banners',
            self::Setups => 'Account setups',
            self::Approvals => 'All role requests',
            self::Events => 'Marketplace events',
            self::Reconciliation => 'Marketplace comparison',
            self::Import => 'Data import',
            self::System => 'System status',
            self::Audit => 'Audit log',
        };
    }

    /** What it allows, for the Super Admin who gives it. */
    public function description(): string
    {
        return match ($this) {
            self::Overview => 'See the numbers and charts of all practices.',
            self::Reports => 'See and download the training results and certificates of everyone.',
            self::Companies => 'See all practices, assign courses to them and change their logo.',
            self::Courses => 'Create, change, publish and delete global courses, and set the quiz rules.',
            self::Paths => 'Create, change and publish global learning paths.',
            self::Sessions => 'Plan sessions for all practices and note who came.',
            self::Rules => 'Set rules that enroll people in all practices.',
            self::Policies => 'Write and publish policies for everyone.',
            self::Categories => 'Add and rename the categories of courses.',
            self::Certificates => 'Change how certificates look, and whether anyone can check them.',
            self::Banners => 'Add and remove the pictures above the courses.',
            self::Setups => 'Let people into a practice, and repeat setups that failed.',
            self::Approvals => 'Make people Practice Admin when they ask for it.',
            self::Events => 'See what the Marketplace reported, and repeat what failed.',
            self::Reconciliation => 'Compare access with the Marketplace and repair it.',
            self::Import => 'Bring practices, people, roles and records over from Moodle.',
            self::System => 'See the state of the connection and of the background work.',
            self::Audit => 'See who changed what, in all practices.',
        };
    }
}
