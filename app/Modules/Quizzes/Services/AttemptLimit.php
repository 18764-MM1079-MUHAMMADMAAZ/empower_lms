<?php

namespace App\Modules\Quizzes\Services;

use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Models\QuizExtraAttempt;
use Carbon\CarbonInterface;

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

    /** When someone may try again, or null when they may now. An attempt that their practice added needs no waiting. */
    public function opensAt(Quiz $quiz, int $enrollmentId): ?CarbonInterface
    {
        $mine = fn (string $model) => $model::query()->where('quiz_id', $quiz->id)->where('enrollment_id', $enrollmentId);
        $last = $quiz->retry_wait_hours === null ? null : $mine(QuizAttempt::class)->latest('number')->first()?->submitted_at;

        if ($last === null || $mine(QuizExtraAttempt::class)->where('created_at', '>=', $last)->exists()) {
            return null;
        }

        $opens = $last->addHours($quiz->retry_wait_hours);

        return $opens->isFuture() ? $opens : null;
    }
}
