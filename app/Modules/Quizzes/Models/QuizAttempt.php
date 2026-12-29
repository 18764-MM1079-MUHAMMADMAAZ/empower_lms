<?php

namespace App\Modules\Quizzes\Models;

use App\Modules\Enrollments\Models\Enrollment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One time that someone takes a quiz. It holds the right answers: show learners only questionsShown().
 *
 * @property list<array{id: int, type: string, text: string, options: list<array{id: int, text: string, correct: bool}>}> $questions
 * @property array<int, list<int>> $answers the chosen options by question ID
 */
class QuizAttempt extends Model
{
    protected $hidden = ['questions'];

    protected $attributes = ['position' => 1, 'ended_by_leaving' => false];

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
            'rules' => 'array',
            'statement_accepted_at' => 'datetime',
            'ended_by_leaving' => 'boolean',
        ];
    }

    /** One of Quiz::RULES as it was when the attempt began. */
    public function rule(string $name): bool|int|null
    {
        return $this->rules[$name] ?? null;
    }

    /** Whether this is the device that may go on. @param  string|null  $device  what its session holds */
    public function isOn(?string $device): bool
    {
        return ! $this->rule('one_device') || $this->device === self::deviceHash($device);
    }

    public static function deviceHash(?string $device): string
    {
        return hash('sha256', (string) $device);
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

    /** @return array<int, bool> by question ID; right when exactly the right options were chosen. Learners never see it, only their score. */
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

    /** @return HasMany<QuizLeave, $this> */
    public function leaves(): HasMany
    {
        return $this->hasMany(QuizLeave::class);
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
