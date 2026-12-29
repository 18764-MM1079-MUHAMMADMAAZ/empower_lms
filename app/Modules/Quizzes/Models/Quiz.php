<?php

namespace App\Modules\Quizzes\Models;

use App\Modules\Courses\Models\Lesson;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The settings of a quiz lesson. */
#[UseFactory(QuizFactory::class)]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory;

    /** What an attempt keeps from the quiz when it begins, so that a change does not reach it. */
    public const array RULES = ['watch_leaving', 'max_leaves', 'full_screen', 'show_name', 'no_going_back', 'one_device'];

    protected $attributes = ['watch_leaving' => true, 'full_screen' => false, 'show_name' => true, 'no_going_back' => false, 'one_device' => false, 'needs_statement' => false, 'new_questions_first' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['shuffle' => 'boolean', 'watch_leaving' => 'boolean', 'full_screen' => 'boolean', 'show_name' => 'boolean', 'no_going_back' => 'boolean', 'one_device' => 'boolean', 'needs_statement' => 'boolean', 'new_questions_first' => 'boolean'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class)->withTrashed();
    }

    /** @return HasMany<QuizQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    /** @return HasMany<QuizAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
