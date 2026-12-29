<?php

namespace App\Modules\Quizzes\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizExtraAttempt;
use App\Modules\Quizzes\Notifications\ExtraAttemptAllowed;
use App\Modules\Quizzes\Services\AttemptLimit;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gives someone who used up their attempts one more. Nobody can give it to themselves. */
class AllowExtraAttempt
{
    public function __construct(private readonly CompanyAccess $access, private readonly AttemptLimit $limit, private readonly AuditLogger $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Enrollment $enrollment, Quiz $quiz, User $by): void
    {
        DB::transaction(function () use ($enrollment, $quiz, $by): void {
            Company::query()->lockForUpdate()->findOrFail($enrollment->company_id);
            $enrollment = Enrollment::query()->with('member.user')->lockForUpdate()->findOrFail($enrollment->id);

            if (! $this->access->allows($by, $enrollment->company_id, CompanyPermission::ManageEnrollments) || $enrollment->member->user_id === $by->id) {
                throw new AuthorizationException('You cannot change this enrollment.');
            }

            if ($quiz->lesson->course_id !== $enrollment->course_id || $this->limit->left($quiz, $enrollment->id) !== 0) {
                throw ValidationException::withMessages(['enrollment' => 'This person still has attempts for this quiz.']);
            }

            (new QuizExtraAttempt)->forceFill(['enrollment_id' => $enrollment->id, 'quiz_id' => $quiz->id, 'granted_by' => $by->id])->save();
            $this->audit->record(AuditAction::QuizAttemptAllowed, $enrollment, $enrollment->company_id, $by, after: ['quiz' => $quiz->lesson->title]);
            $enrollment->member->user->notify(new ExtraAttemptAllowed($enrollment->company_id, $enrollment->id, $quiz->lesson_id, $quiz->lesson->title));
        });
    }
}
