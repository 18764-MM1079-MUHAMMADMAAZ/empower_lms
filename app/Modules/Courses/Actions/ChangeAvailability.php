<?php

namespace App\Modules\Courses\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\CompanyCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Decides which practices can use a global course. Existing training records are not touched. */
class ChangeAvailability
{
    /** What one practice gets is decided on the page of the course and on the page of the practice. */
    private const array FOR_ONE_PRACTICE = [PlatformPermission::Courses, PlatformPermission::Companies];

    public function __construct(private readonly CourseAccess $access, private readonly AuditLogger $audit) {}

    /** @throws AuthorizationException */
    public function setDefault(Course $course, bool $isAvailable, User $by): void
    {
        $this->change($course, $by, [PlatformPermission::Courses], function (Course $course) use ($isAvailable, $by): void {
            if ($course->is_available_by_default !== $isAvailable) {
                $course->forceFill(['is_available_by_default' => $isAvailable])->save();
                $this->audit->record(AuditAction::CourseAvailabilityChanged, $course, null, $by, ['by_default' => ! $isAvailable], ['by_default' => $isAvailable]);
            }
        });
    }

    /**
     * @param  string|null  $from  Y-m-d; both days count
     *
     * @throws AuthorizationException
     */
    public function setFor(Course $course, Company $company, bool $isAvailable, ?string $from, ?string $until, User $by): void
    {
        $this->change($course, $by, self::FOR_ONE_PRACTICE, function (Course $course) use ($company, $isAvailable, $from, $until, $by): void {
            $setting = CompanyCourse::query()->where('course_id', $course->id)->where('company_id', $company->id)->first() ?? new CompanyCourse;
            $before = $setting->exists ? $this->describe($setting) : null;
            $setting->forceFill([
                'course_id' => $course->id,
                'company_id' => $company->id,
                'is_available' => $isAvailable,
                // Dates only say when the practice can use it.
                'available_from' => $isAvailable ? $from : null,
                'available_until' => $isAvailable ? $until : null,
            ])->save();
            $this->audit->record(AuditAction::CourseAvailabilityChanged, $course, $company->id, $by, $before, $this->describe($setting));
        });
    }

    /**
     * Assigns the course to a practice without dates, or takes it away. A practice that then has what
     * the course's default says needs no setting of its own.
     *
     * @throws AuthorizationException
     */
    public function assign(Course $course, Company $company, bool $isAssigned, User $by): void
    {
        $course->refresh()->is_available_by_default === $isAssigned
            ? $this->clearFor($course, $company, $by)
            : $this->setFor($course, $company, $isAssigned, null, null, $by);
    }

    /**
     * The practice follows the course's default again.
     *
     * @throws AuthorizationException
     */
    public function clearFor(Course $course, Company $company, User $by): void
    {
        $this->change($course, $by, self::FOR_ONE_PRACTICE, function (Course $course) use ($company, $by): void {
            $setting = CompanyCourse::query()->where('course_id', $course->id)->where('company_id', $company->id)->first();

            if ($setting !== null) {
                $setting->delete();
                $this->audit->record(AuditAction::CourseAvailabilityChanged, $course, $company->id, $by, before: $this->describe($setting));
            }
        });
    }

    /**
     * @param  non-empty-list<PlatformPermission>  $allowedWith  any one of them is enough
     * @param  Closure(Course): void  $change
     */
    private function change(Course $course, User $by, array $allowedWith, Closure $change): void
    {
        DB::transaction(function () use ($course, $by, $allowedWith, $change): void {
            $course = Course::query()->lockForUpdate()->findOrFail($course->id);

            if (! $course->isGlobal()) {
                throw new InvalidArgumentException('A practice\'s own course is always for that practice only.');
            }

            $enough = array_find($allowedWith, fn (PlatformPermission $part): bool => $this->access->canManage($by, null, $part));
            $this->access->authorize($by, null, $enough ?? $allowedWith[0]);
            $change($course);
        });
    }

    /** @return array{available: bool, from: string|null, until: string|null} */
    private function describe(CompanyCourse $setting): array
    {
        return ['available' => $setting->is_available, 'from' => $setting->available_from?->toDateString(), 'until' => $setting->available_until?->toDateString()];
    }
}
