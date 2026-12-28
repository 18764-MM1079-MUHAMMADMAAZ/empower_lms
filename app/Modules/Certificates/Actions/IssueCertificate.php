<?php

namespace App\Modules\Certificates\Actions;

use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Services\CertificateNumber;
use App\Modules\Enrollments\Models\Enrollment;

class IssueCertificate
{
    /** Changing the look means a new view and a new name here. Old certificates keep theirs. */
    public const string DESIGN = 'v1';

    /** FinishCourse calls this in its own transaction, for an enrollment that has just been finished. */
    public function for(Enrollment $enrollment): ?Certificate
    {
        if (! $enrollment->course->gives_certificate) {
            return null;
        }

        $certificate = (new Certificate)->forceFill([
            'enrollment_id' => $enrollment->id,
            'company_id' => $enrollment->company_id,
            'user_id' => $enrollment->member->user_id,
            'number' => CertificateNumber::make(),
            'design' => self::DESIGN,
            'learner_name' => $enrollment->member->user->name,
            'course_title' => $enrollment->course->title,
            'company_name' => $enrollment->company->name,
            'completed_at' => $enrollment->completed_at,
            'issued_at' => now(),
        ]);
        $certificate->save();

        return $certificate;
    }
}
