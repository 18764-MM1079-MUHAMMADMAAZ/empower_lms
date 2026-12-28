<?php

namespace App\Modules\Quizzes\Enums;

enum QuestionType: string
{
    case Single = 'single';
    case Multiple = 'multiple';
    case TrueFalse = 'true_false';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'One right answer',
            self::Multiple => 'Several right answers',
            self::TrueFalse => 'True or false',
        };
    }
}
