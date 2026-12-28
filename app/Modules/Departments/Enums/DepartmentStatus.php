<?php

namespace App\Modules\Departments\Enums;

enum DepartmentStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
