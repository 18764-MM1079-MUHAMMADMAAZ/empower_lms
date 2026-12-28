<?php

namespace Database\Factories;

use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A text lesson.
 *
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    protected $model = Lesson::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_section_id' => CourseSection::factory(),
            'course_id' => fn (array $lesson) => CourseSection::query()->findOrFail($lesson['course_section_id'])->course_id,
            'title' => fake()->sentence(3),
            'type' => LessonType::Text,
            'position' => 1,
            'is_required' => true,
            'body' => '<p>'.fake()->paragraph().'</p>',
        ];
    }
}
