<?php

namespace Database\Factories;

use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_member_id' => CompanyMember::factory(),
            'company_id' => fn (array $enrollment) => CompanyMember::query()->findOrFail($enrollment['company_member_id'])->company_id,
            'course_id' => Course::factory(),
            'status' => EnrollmentStatus::Active,
            'cycle' => 1,
            'assignment_source' => AssignmentSource::Manual,
            'enrolled_at' => now(),
        ];
    }

    public function completed(): static
    {
        return $this->state(['status' => EnrollmentStatus::Completed, 'completed_at' => now()]);
    }
}
