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
}
