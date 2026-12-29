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
