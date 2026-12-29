<?php

namespace App\Modules\Roles\Enums;

/** What someone may do inside one company. Check it with CompanyAccess. */
enum CompanyPermission: string
{
    case ViewMembers = 'members.view';
    case ManageMembers = 'members.manage';
    case ManageRoles = 'roles.manage';
    case ManageCourses = 'courses.manage';
    case ManageEnrollments = 'enrollments.manage';

    /** The training results of the whole practice, without the right to change anything. */
    case ViewReports = 'reports.view';

    public function label(): string
    {
        return match ($this) {
            self::ViewMembers => 'See people',
            self::ManageMembers => 'Manage people',
            self::ManageRoles => 'Manage roles',
            self::ManageCourses => 'Manage courses',
            self::ManageEnrollments => 'Manage enrollments',
            self::ViewReports => 'See reports',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ViewMembers => 'Open the list of people of the practice and their pages.',
            self::ManageMembers => 'Invite and suspend people, change training roles, and look after departments and groups.',
            self::ManageRoles => 'Make someone Practice Admin or learner, and decide role requests.',
            self::ManageCourses => 'Create the courses of the practice and set its course rules.',
            self::ManageEnrollments => 'Enroll people, pause or withdraw them, and allow another quiz attempt.',
            self::ViewReports => 'See the training results of the whole practice and download them.',
        };
    }
}
