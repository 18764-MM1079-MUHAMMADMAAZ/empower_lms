<?php

namespace App\Modules\Courses\Services;

use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Data\PracticeCourse;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\CompanyCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use Illuminate\Support\Collection;

/** What Empower has assigned to practices, for its own pages. What people may open is decided by Course::availableTo(). */
class PracticeCourses
{
    /** @return Collection<int, PracticeCourse> all global courses that are not archived, by title */
    public function of(Company $company): Collection
    {
        $settings = CompanyCourse::query()->where('company_id', $company->id)->get()->keyBy('course_id');
        $people = Enrollment::query()->where('company_id', $company->id)->toBase()->groupBy('course_id')->select('course_id')
            ->selectRaw('sum(status in (?, ?)) as learning, sum(status = ?) as finished', [EnrollmentStatus::Active->value, EnrollmentStatus::Suspended->value, EnrollmentStatus::Completed->value])->get()->keyBy('course_id');

        return Course::query()->with('category')->whereNull('owner_company_id')->where('status', '!=', CourseStatus::Archived)->orderBy('title')->orderBy('id')->get()
            ->map(fn (Course $course): PracticeCourse => new PracticeCourse($course, $settings->get($course->id), (int) ($people->get($course->id)->learning ?? 0), (int) ($people->get($course->id)->finished ?? 0)));
    }

    /**
     * How many courses each practice can use today, its own included.
     *
     * @param  Collection<int, int>  $companyIds
     * @return array<int, int> by company ID
     */
    public function counts(Collection $companyIds): array
    {
        $published = Course::query()->where('status', CourseStatus::Published);
        $byDefault = (clone $published)->whereNull('owner_company_id')->pluck('is_available_by_default', 'id');
        $own = (clone $published)->whereIn('owner_company_id', $companyIds)->toBase()->groupBy('owner_company_id')->selectRaw('owner_company_id, count(*) as number')->pluck('number', 'owner_company_id');
        $settings = CompanyCourse::query()->whereIn('company_id', $companyIds)->whereIn('course_id', $byDefault->keys())->get()->groupBy('company_id');
        $usual = $byDefault->filter()->count();

        return $companyIds->mapWithKeys(fn (int $id): array => [$id => $usual + (int) $own->get($id)
            - $settings->get($id, collect())->filter(fn (CompanyCourse $setting): bool => (bool) $byDefault[$setting->course_id])->count()
            + $settings->get($id, collect())->filter(fn (CompanyCourse $setting): bool => $setting->is_available && $setting->coversToday())->count()])->all();
    }
}
