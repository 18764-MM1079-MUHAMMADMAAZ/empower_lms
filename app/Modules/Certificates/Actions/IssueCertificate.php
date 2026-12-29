<?php

namespace App\Modules\Certificates\Actions;

use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Certificates\Models\CertificateDesignVersion;
use App\Modules\Certificates\Models\CertificateSetting;
use App\Modules\Certificates\Services\CertificateNumber;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Models\Enrollment;
use Carbon\CarbonInterface;

class IssueCertificate
{
    /** The design that is built in. Changing its look means a new view and a new name here. Old certificates keep theirs. */
    public const string DESIGN = 'v1';

    /** The certificate was drawn with a version of a design from the certificate page. */
    public const string CUSTOM = 'custom';

    /**
     * FinishCourse calls this in its own transaction, for an enrollment that has just been finished.
     *
     * @param  string|null  $number  of a certificate that Moodle issued, with its date
     */
    public function for(Enrollment $enrollment, ?string $number = null, ?CarbonInterface $issuedAt = null): ?Certificate
    {
        if (! $enrollment->course->gives_certificate) {
            return null;
        }

        $version = $this->designVersion($enrollment->course);
        $certificate = (new Certificate)->forceFill([
            'enrollment_id' => $enrollment->id,
            'company_id' => $enrollment->company_id,
            'user_id' => $enrollment->member->user_id,
            'number' => $number ?? CertificateNumber::make(),
            'design' => $version === null ? self::DESIGN : self::CUSTOM,
            'certificate_design_version_id' => $version?->id,
            'learner_name' => $enrollment->member->user->name,
            'course_title' => $enrollment->course->title,
            'company_name' => $enrollment->company->name,
            'completed_at' => $enrollment->completed_at,
            'issued_at' => $issuedAt ?? now(),
            'expires_on' => $enrollment->expires_on?->toDateString(),
        ]);
        $certificate->save();

        return $certificate;
    }

    /** The one of the course, or else the standard one. An archived design is passed over. */
    private function designVersion(Course $course): ?CertificateDesignVersion
    {
        foreach ([$course->certificate_design_id, CertificateSetting::current()->standard_design_id] as $designId) {
            if ($designId !== null && CertificateDesign::query()->active()->whereKey($designId)->exists()) {
                return CertificateDesignVersion::query()->where('certificate_design_id', $designId)->latest('id')->firstOrFail();
            }
        }

        return null;
    }
}
