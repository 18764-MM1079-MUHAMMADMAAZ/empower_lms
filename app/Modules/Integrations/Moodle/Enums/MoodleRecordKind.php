<?php

namespace App\Modules\Integrations\Moodle\Enums;

enum MoodleRecordKind: string
{
    case Company = 'company';
    case Department = 'department';
    case User = 'user';
    case Course = 'course';
    /** By the ID of the course module. */
    case Lesson = 'lesson';
    case CertificateDesign = 'certificate_design';
    /** By the ID in local_iomad_track. */
    case Enrollment = 'enrollment';
    case QuizAttempt = 'quiz_attempt';
}
