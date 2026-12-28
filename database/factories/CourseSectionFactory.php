<?php

namespace Database\Factories;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseSection>
 */
class CourseSectionFactory extends Factory
{
    protected $model = CourseSection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['course_id' => Course::factory(), 'title' => fake()->sentence(3), 'position' => 1];
    }
}
