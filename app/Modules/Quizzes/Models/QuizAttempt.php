<?php

namespace App\Modules\Quizzes\Models;

use App\Modules\Enrollments\Models\Enrollment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time that someone takes a quiz. It holds the right answers: show learners only questionsShown().
 *
 * @property list<array{id: int, type: string, text: string, options: list<array{id: int, text: string, correct: bool}>}> $questions
 * @property array<int, list<int>> $answers the chosen options by question ID
 */
class QuizAttempt extends Model
{
    protected $hidden = ['questions'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'questions' => 'array',
            'answers' => 'array',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'passed' => 'boolean',
        ];
    }

    public function isOpen(): bool
    {
        return $this->submitted_at === null;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->expires_at !== null && ! $this->expires_at->isFuture();
    }

    /** @return list<array{id: int, type: string, text: string, options: list<array{id: int, text: string}>}> without the right answers */
    public function questionsShown(): array
    {
        return array_map(fn (array $question): array => [
            'id' => $question['id'], 'type' => $question['type'], 'text' => $question['text'],
            'options' => array_map(fn (array $option): array => ['id' => $option['id'], 'text' => $option['text']], $question['options']),
        ], $this->questions);
    }

    /** @return array<int, bool> by question ID; empty while the attempt is open */
    public function results(): array
    {
        return $this->isOpen() ? [] : $this->marks();
    }

    /** @return array<int, bool> a question is right when exactly the right options were chosen */
    public function marks(): array
    {
        $marks = [];

        foreach ($this->questions as $question) {
            $right = array_column(array_filter($question['options'], fn (array $option): bool => $option['correct']), 'id');
            $chosen = $this->answers[$question['id']] ?? [];
            sort($right);
            sort($chosen);
            $marks[$question['id']] = $right === $chosen;
        }

        return $marks;
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }
}
