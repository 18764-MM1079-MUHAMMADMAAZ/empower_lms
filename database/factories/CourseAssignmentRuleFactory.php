<?php

namespace Database\Factories;

use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A rule of Empower for everyone.
 *
 * @extends Factory<CourseAssignmentRule>
 */
class CourseAssignmentRuleFactory extends Factory
{
    protected $model = CourseAssignmentRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['course_id' => Course::factory(), 'effect' => RuleEffect::Assign];
    }
}
