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
    /** The finished course was about to be no longer valid. */
    case Renewal = 'renewal';
}
