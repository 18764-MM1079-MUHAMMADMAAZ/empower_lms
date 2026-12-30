<?php

namespace App\Modules\Courses\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Data\CourseDates;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates and changes a course. Prerequisites and availability have their own actions. */
class ManageCourse
{
    public function __construct(private readonly CourseAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @param  Company|null  $owner  null for a global course
     *
     * @throws AuthorizationException
     */
    public function create(?Company $owner, string $title, User $by): Course
    {
        $this->access->authorize($by, $owner?->id, PlatformPermission::Courses);

        return DB::transaction(function () use ($owner, $title, $by): Course {
            $course = (new Course)->forceFill(['owner_company_id' => $owner?->id, 'title' => trim($title)]);
            $course->save();
            $this->audit->record(AuditAction::CourseCreated, $course, $owner?->id, $by, after: ['title' => $course->title]);

            return $course;
        });
    }

    /**
     * @param  bool|null  $inOrder  whether lessons must be done one after the other; null leaves it
     * @param  bool|null  $givesCertificate  to people who finish from now on; null leaves it
     * @param  int|false|null  $certificateDesignId  null is the standard design; false leaves it
     * @param  CourseDates|null  $dates  for people who are enrolled or finish from now on; null leaves them
     * @param  bool|null  $asksFeedback  from people who finished; null leaves it
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(Course $course, string $title, ?string $description, ?int $categoryId, User $by, ?bool $inOrder = null, ?bool $givesCertificate = null, int|false|null $certificateDesignId = false, ?CourseDates $dates = null, ?bool $asksFeedback = null): void
    {
        DB::transaction(function () use ($course, $title, $description, $categoryId, $by, $inOrder, $givesCertificate, $certificateDesignId, $dates, $asksFeedback): void {
            $course = $this->locked($course, $by);
            $course->forceFill(['title' => trim($title), 'description' => trim((string) $description) ?: null, 'category_id' => $categoryId, 'lessons_in_order' => $inOrder ?? $course->lessons_in_order, 'gives_certificate' => $givesCertificate ?? $course->gives_certificate, 'asks_feedback' => $asksFeedback ?? $course->asks_feedback, ...($dates?->toArray() ?? [])]);

            if ($certificateDesignId !== false && $certificateDesignId !== $course->certificate_design_id) {
                if ($certificateDesignId !== null && CertificateDesign::query()->active()->whereKey($certificateDesignId)->doesntExist()) {
                    throw ValidationException::withMessages(['design' => 'Choose a design from the list.']);
                }

                $course->forceFill(['certificate_design_id' => $certificateDesignId]);
            }

            $changed = array_keys($course->getDirty());

            if ($changed === []) {
                return;
            }

            $before = array_intersect_key($course->getOriginal(), array_flip($changed));
            $after = $course->getDirty();
            $course->save();
            $this->audit->record(AuditAction::CourseUpdated, $course, $course->owner_company_id, $by, $before, $after);
        });
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function changeStatus(Course $course, CourseStatus $status, User $by): void
    {
        DB::transaction(function () use ($course, $status, $by): void {
            $course = $this->locked($course, $by);

            if ($course->status === $status) {
                return;
            }

            if (! $course->status->canBecome($status)) {
                throw ValidationException::withMessages(['status' => "A course that is {$course->status->value} cannot become {$status->value}."]);
            }

            if ($status === CourseStatus::Published && $course->lessons()->doesntExist()) {
                throw ValidationException::withMessages(['status' => 'Add at least one lesson before you publish this course.']);
            }

            $before = $course->status;
            $course->forceFill(['status' => $status])->save();
            $this->audit->record(AuditAction::CourseStatusChanged, $course, $course->owner_company_id, $by, ['status' => $before->value], ['status' => $status->value]);
        });
    }

    /** @throws AuthorizationException */
    private function locked(Course $course, User $by): Course
    {
        $course = Course::query()->lockForUpdate()->findOrFail($course->id);
        $this->access->authorize($by, $course->owner_company_id, PlatformPermission::Courses);

        return $course;
    }
}
