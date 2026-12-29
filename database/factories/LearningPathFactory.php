<?php

namespace Database\Factories;

use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Paths\Models\LearningPath;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A published path of Empower. Use for($company, 'owner') for a practice's own.
 *
 * @extends Factory<LearningPath>
 */
class LearningPathFactory extends Factory
{
    protected $model = LearningPath::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['title' => fake()->unique()->sentence(3), 'status' => CourseStatus::Published];
    }

    /** In this order. */
    public function through(Course ...$courses): static
    {
        return $this->afterCreating(function (LearningPath $path) use ($courses): void {
            foreach ($courses as $index => $course) {
                $path->courses()->attach($course->id, ['position' => $index + 1]);
            }
        });
    }
}
