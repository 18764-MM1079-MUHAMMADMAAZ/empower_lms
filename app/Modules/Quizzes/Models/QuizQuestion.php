<?php

namespace App\Modules\Quizzes\Models;

use App\Modules\Quizzes\Enums\QuestionType;
use Illuminate\Database\Eloquent\Model;

/**
 * @property list<array{text: string, correct: bool}> $options
 */
class QuizQuestion extends Model
{
    protected $hidden = ['options'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => QuestionType::class, 'options' => 'array'];
    }
}
