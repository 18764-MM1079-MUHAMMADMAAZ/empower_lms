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
}
