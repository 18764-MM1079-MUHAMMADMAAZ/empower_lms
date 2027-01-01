<?php

namespace App\Modules\Learning\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Badges\Services\NewAchievements;
use App\Modules\Certificates\Actions\IssueCertificate;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Notifications\CourseFinished;
use App\Modules\Learning\Services\CourseProgress;
use App\Support\LocalTime;

/** The only place where an enrollment becomes finished. It stays finished, whatever changes in the course later. */
class FinishCourse
{
    public function __construct(private readonly CourseProgress $progress, private readonly IssueCertificate $certificates, private readonly AuditLogger $audit, private readonly NewAchievements $achievements) {}

    /**
     * Finishes the enrollment when everything needed is done.
     *
     * @param  Enrollment  $enrollment  locked by the caller, who has checked that the course is open to the learner
     */
    public function whenComplete(Enrollment $enrollment, ?User $by): bool
    {
        if ($enrollment->status !== EnrollmentStatus::Active || ! $this->progress->for(collect([$enrollment]))[$enrollment->id]->isComplete()) {
            return false;
        }

        $this->achievements->watch($enrollment->member->user);
        $months = $enrollment->course->valid_months;
        $enrollment->forceFill(['status' => EnrollmentStatus::Completed, 'completed_at' => now(), 'expires_on' => $months === null ? null : LocalTime::now()->addMonthsNoOverflow($months)->toDateString()])->save();
        $this->audit->record(AuditAction::EnrollmentStatusChanged, $enrollment, $enrollment->company_id, $by, ['status' => EnrollmentStatus::Active->value], ['status' => EnrollmentStatus::Completed->value]);
        $certificate = $this->certificates->for($enrollment);
        $enrollment->member->user->notify(new CourseFinished($enrollment->company_id, $enrollment->course->title, $certificate !== null));

        return true;
    }
}
