<?php

namespace App\Modules\Quizzes\Jobs;

use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Quizzes\Actions\TakeQuiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Scores attempts whose time is over and whose page was closed. It gives no access to anything: it
 * records the result of what was answered in time.
 */
class CloseOverdueAttempts implements ShouldQueue
{
    use Queueable;

    public function handle(TakeQuiz $quizzes): void
    {
        QuizAttempt::query()->whereNull('submitted_at')->where('expires_at', '<=', now())->select(['id', 'enrollment_id'])->with('enrollment:id,company_id')->eachById(fn (QuizAttempt $found) => DB::transaction(function () use ($quizzes, $found): void {
            Company::query()->sharedLock()->findOrFail($found->enrollment->company_id);
            $enrollment = Enrollment::query()->lockForUpdate()->findOrFail($found->enrollment_id);
            $attempt = QuizAttempt::query()->with('quiz.lesson')->lockForUpdate()->findOrFail($found->id);

            // The learner may have come back meanwhile.
            if ($attempt->isOverdue()) {
                $quizzes->handIn($attempt, $enrollment, $attempt->quiz);
            }
        }));
    }
}
