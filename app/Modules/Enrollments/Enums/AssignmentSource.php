<?php

namespace App\Modules\Enrollments\Enums;

/** How an enrollment came about. */
enum AssignmentSource: string
{
    case Manual = 'manual';
    case Rule = 'rule';
    case BulkUpload = 'bulk_upload';
    /** It was an enrollment in Moodle. */
    case Import = 'import';
}
