<?php

namespace Database\Factories;

use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Quizzes\Enums\QuestionType;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A quiz without limits and in a fixed order.
 *
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    protected $model = Quiz::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['lesson_id' => Lesson::factory()->state(['type' => LessonType::Quiz, 'body' => null]), 'pass_percent' => 80, 'shuffle' => false];
    }

    /** @param  list<string>  $right  the texts of the right options */
    public function question(string $text, array $options, array $right, QuestionType $type = QuestionType::Single): static
    {
        return $this->afterCreating(fn (Quiz $quiz) => (new QuizQuestion)->forceFill([
            'quiz_id' => $quiz->id, 'position' => $quiz->questions()->count() + 1, 'type' => $type, 'text' => $text,
            'options' => array_map(fn (string $option): array => ['text' => $option, 'correct' => in_array($option, $right, true)], $options),
        ])->save());
    }
}
