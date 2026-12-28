<?php

namespace App\Modules\Roles\Enums;

/** Roles inside one company. Every member can follow their own training without needing a role. */
enum AccessRole: string
{
    case CompanyAdmin = 'company_admin';
    case CompanyManager = 'company_manager';
    case DepartmentManager = 'department_manager';
    case OfficeManager = 'office_manager';
    case Instructor = 'instructor';
    case Learner = 'learner';

    public function label(): string
    {
        return match ($this) {
            self::CompanyAdmin => 'Company Admin',
            self::CompanyManager => 'Company Manager',
            self::DepartmentManager => 'Department Manager',
            self::OfficeManager => 'Office Manager',
            self::Instructor => 'Instructor',
            self::Learner => 'Learner',
        };
    }

    /**
     * Company-wide permissions only. What a department manager, office manager or instructor may do
     * is limited further and arrives with those features.
     *
     * @return list<CompanyPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::CompanyAdmin => CompanyPermission::cases(),
            self::CompanyManager => [CompanyPermission::ViewMembers, CompanyPermission::ManageMembers, CompanyPermission::ManageEnrollments],
            default => [],
        };
    }
}
