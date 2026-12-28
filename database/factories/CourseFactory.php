<?php

namespace Database\Factories;

use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A published global course. Use for($company, 'owner') for a company's own.
 *
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->sentence(4),
            'description' => fake()->paragraph(),
            'status' => CourseStatus::Published,
            'is_available_by_default' => true,
        ];
    }
}
