<?php

namespace App\Modules\Roles\Enums;

/**
 * Roles inside one company. Every member is a learner without needing a role for it. Super Admins
 * look after all companies and are not listed here (PlatformAdmin).
 */
enum AccessRole: string
{
    case CompanyAdmin = 'company_admin';
    case Learner = 'learner';

    public function label(): string
    {
        return match ($this) {
            self::CompanyAdmin => 'Practice Admin',
            self::Learner => 'Learner',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CompanyAdmin => 'Runs one practice: its people, courses, enrollments and reports. Usually follows from the Marketplace.',
            self::Learner => 'Takes the assigned courses and keeps the certificates. Everyone in a practice is a learner.',
        };
    }

    /**
     * Company-wide permissions only. What department managers see depends on their departments
     * (PeopleAccess).
     *
     * @return list<CompanyPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::CompanyAdmin => CompanyPermission::cases(),
            self::Learner => [],
        };
    }
}
