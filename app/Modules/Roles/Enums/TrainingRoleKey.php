<?php

namespace App\Modules\Roles\Enums;

/** The training roles the application itself refers to. The table can hold more. */
enum TrainingRoleKey: string
{
    case Admin = 'admin';
    case Provider = 'provider';
    case NursePractitioner = 'np';
    case OfficeManager = 'office_manager';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Provider => 'Provider',
            self::NursePractitioner => 'NP',
            self::OfficeManager => 'Office Manager',
        };
    }
}
