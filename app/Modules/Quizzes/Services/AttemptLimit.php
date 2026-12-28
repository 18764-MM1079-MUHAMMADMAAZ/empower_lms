<?php

namespace App\Modules\Quizzes\Services;

use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Models\QuizExtraAttempt;

class AttemptLimit
{
    /** How many attempts someone still has, with the ones their practice added. Null means no limit. */
    public function left(Quiz $quiz, int $enrollmentId): ?int
    {
        if ($quiz->max_attempts === null) {
            return null;
        }

        $mine = fn (string $model) => $model::query()->where('quiz_id', $quiz->id)->where('enrollment_id', $enrollmentId)->count();

        return max(0, $quiz->max_attempts + $mine(QuizExtraAttempt::class) - $mine(QuizAttempt::class));
    }
}
