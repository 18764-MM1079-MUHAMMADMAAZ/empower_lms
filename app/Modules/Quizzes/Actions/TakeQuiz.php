<?php

namespace App\Modules\Quizzes\Actions;

use App\Models\User;
use App\Modules\Badges\Services\NewAchievements;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Actions\FinishCourse;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Learning\Services\OpenCourse;
use App\Modules\Quizzes\Enums\LeaveKind;
use App\Modules\Quizzes\Enums\QuestionType;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Models\QuizLeave;
use App\Modules\Quizzes\Models\QuizQuestion;
use App\Modules\Quizzes\Services\AttemptLimit;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * A learner starts, answers and hands in a quiz. The questions, the time and the score are the
 * server's; the browser only sends which options were chosen.
 */
class TakeQuiz
{
    /** More are not kept, only counted against the limit of the quiz. */
    private const int MAX_LEAVES = 200;

    public function __construct(
        private readonly OpenCourse $course,
        private readonly AttemptLimit $limit,
        private readonly RecordLesson $lessons,
        private readonly FinishCourse $finish,
        private readonly NewAchievements $achievements,
    ) {}

    /**
     * Starts an attempt, or goes on with the open one.
     *
     * @param  bool  $hasPromised  accepted the statement to answer without help
     * @param  string|null  $device  a secret that only the session of this device holds
     * @param  bool  $takesOver  goes on here although the quiz is open on another device
     *
     * @throws ValidationException
     */
    public function start(User $user, Company $company, int $enrollmentId, int $lessonId, bool $hasPromised = false, ?string $device = null, bool $takesOver = false): QuizAttempt
    {
        return $this->change($user, $company, $enrollmentId, $lessonId, function (Enrollment $enrollment, Quiz $quiz, ?QuizAttempt $open) use ($hasPromised, $device, $takesOver): QuizAttempt {
            if ($open?->isOverdue()) {
                return $this->handIn($open, $enrollment, $quiz);
            }

            if ($open !== null) {
                if ($takesOver && ! $open->isOn($device)) {
                    $open->forceFill(['device' => QuizAttempt::deviceHash($device)])->save();

                    return $this->recordLeave($open, LeaveKind::Device, $enrollment, $quiz);
                }

                return $open;
            }

            if ($this->attempts($enrollment, $quiz)->where('passed', true)->exists()) {
                throw ValidationException::withMessages(['quiz' => 'You have passed this quiz already.']);
            }

            if ($this->limit->left($quiz, $enrollment->id) === 0) {
                throw ValidationException::withMessages(['quiz' => 'You have no attempts left. Your practice can allow another one.']);
            }

            $opens = $this->limit->opensAt($quiz, $enrollment->id);

            if ($opens !== null) {
                throw ValidationException::withMessages(['quiz' => 'You can try again '.$opens->diffForHumans().'.']);
            }

            if ($quiz->needs_statement && ! $hasPromised) {
                throw ValidationException::withMessages(['hasPromised' => 'Accept this before you start.']);
            }

            // Also checks the order of the lessons.
            $this->course->lesson($enrollment, $quiz->lesson_id);
            $attempt = (new QuizAttempt)->forceFill([
                'enrollment_id' => $enrollment->id,
                'quiz_id' => $quiz->id,
                'number' => (int) $this->attempts($enrollment, $quiz)->max('number') + 1,
                'questions' => $this->draw($quiz, $enrollment),
                'answers' => [],
                'pass_percent' => $quiz->pass_percent,
                'started_at' => now(),
                'expires_at' => $quiz->time_limit_minutes === null ? null : now()->addMinutes($quiz->time_limit_minutes),
                'submitted_at' => null,
                'rules' => $quiz->only(Quiz::RULES),
                'device' => $quiz->one_device ? QuizAttempt::deviceHash($device) : null,
                'statement_accepted_at' => $quiz->needs_statement ? now() : null,
            ]);
            $attempt->save();

            return $attempt;
        });
    }

    /**
     * Keeps the chosen options and, when asked, hands the attempt in. Answers that arrive after the
     * time limit are not kept: the attempt is then scored with what was there in time.
     *
     * @param  array<array-key, mixed>  $answers  what the browser sent: option IDs by question ID
     *
     * @throws ValidationException
     */
    public function answer(User $user, Company $company, int $enrollmentId, int $lessonId, array $answers, bool $handIn = false, ?string $device = null): QuizAttempt
    {
        return $this->change($user, $company, $enrollmentId, $lessonId, function (Enrollment $enrollment, Quiz $quiz, ?QuizAttempt $open) use ($answers, $handIn, $device): QuizAttempt {
            if ($open === null) {
                throw ValidationException::withMessages(['quiz' => 'This attempt has ended already.']);
            }

            if ($open->isOverdue()) {
                return $this->handIn($open, $enrollment, $quiz);
            }

            $this->refuseOtherDevice($open, $device);
            $open->answers = array_replace($open->answers, $this->known($open, $answers));
            $open->save();

            return $handIn ? $this->handIn($open, $enrollment, $quiz) : $open;
        });
    }

    /**
     * Someone goes on from a question. In a quiz without going back, that question is closed by this.
     *
     * @throws ValidationException
     */
    public function moveOn(User $user, Company $company, int $enrollmentId, int $lessonId, int $from, ?string $device = null): QuizAttempt
    {
        return $this->change($user, $company, $enrollmentId, $lessonId, function (Enrollment $enrollment, Quiz $quiz, ?QuizAttempt $open) use ($from, $device): QuizAttempt {
            if ($open === null) {
                throw ValidationException::withMessages(['quiz' => 'This attempt has ended already.']);
            }

            if ($open->isOverdue()) {
                return $this->handIn($open, $enrollment, $quiz);
            }

            $this->refuseOtherDevice($open, $device);

            if ($open->rule('no_going_back') && $open->position === $from && $from <= count($open->questions)) {
                $open->forceFill(['position' => $from + 1])->save();
            }

            return $open;
        });
    }

    /** Someone left the open quiz. After the number of times that the quiz allows it is handed in. */
    public function leave(User $user, Company $company, int $enrollmentId, int $lessonId, LeaveKind $kind, ?string $device = null): QuizAttempt
    {
        return $this->change($user, $company, $enrollmentId, $lessonId, function (Enrollment $enrollment, Quiz $quiz, ?QuizAttempt $open) use ($kind, $device): QuizAttempt {
            return match (true) {
                // It ended at the same moment.
                $open === null => $this->attempts($enrollment, $quiz)->latest('number')->firstOrFail(),
                $open->isOverdue() => $this->handIn($open, $enrollment, $quiz),
                ! $open->isOn($device) => $open,
                default => $this->recordLeave($open, $kind, $enrollment, $quiz),
            };
        });
    }

    /** Someone who left is back in front of the quiz. */
    public function comeBack(User $user, Company $company, int $enrollmentId, int $lessonId): QuizAttempt
    {
        return $this->change($user, $company, $enrollmentId, $lessonId, function (Enrollment $enrollment, Quiz $quiz, ?QuizAttempt $open): QuizAttempt {
            if ($open?->isOverdue()) {
                return $this->handIn($open, $enrollment, $quiz);
            }

            $open?->leaves()->whereNull('returned_at')->update(['returned_at' => now()]);

            return $open ?? $this->attempts($enrollment, $quiz)->latest('number')->firstOrFail();
        });
    }

    /**
     * Scores an attempt. A pass completes the lesson, and with it perhaps the course.
     *
     * @param  Enrollment  $enrollment  locked by the caller, like the attempt
     */
    public function handIn(QuizAttempt $attempt, Enrollment $enrollment, Quiz $quiz): QuizAttempt
    {
        $this->achievements->watch($enrollment->member->user);
        $marks = $attempt->marks();
        [$correct, $total] = [count(array_filter($marks)), count($marks)];
        $attempt->forceFill([
            'submitted_at' => $attempt->isOverdue() ? $attempt->expires_at : now(),
            'correct' => $correct,
            // Rounded down, so a score that is shown as enough is enough.
            'score_percent' => intdiv(100 * $correct, $total),
            'passed' => 100 * $correct >= $attempt->pass_percent * $total,
        ])->save();

        $attempt->leaves()->whereNull('returned_at')->update(['returned_at' => $attempt->submitted_at]);

        if ($attempt->passed && ! $quiz->lesson->trashed()) {
            $this->lessons->save($enrollment, $quiz->lesson, true);
            $this->finish->whenComplete($enrollment, $enrollment->member->user);
        }

        return $attempt;
    }

    /**
     * @param  Closure(Enrollment, Quiz, ?QuizAttempt): QuizAttempt  $change  with the open attempt
     *
     * @throws ValidationException
     */
    private function change(User $user, Company $company, int $enrollmentId, int $lessonId, Closure $change): QuizAttempt
    {
        return $this->course->change($user, $company, $enrollmentId, function (Enrollment $enrollment) use ($lessonId, $change): QuizAttempt {
            $quiz = Quiz::query()->with('lesson')->where('lesson_id', $enrollment->course->lessons()->findOrFail($lessonId)->id)->firstOrFail();

            return $change($enrollment, $quiz, $this->attempts($enrollment, $quiz)->whereNull('submitted_at')->lockForUpdate()->first());
        });
    }

    private function recordLeave(QuizAttempt $open, LeaveKind $kind, Enrollment $enrollment, Quiz $quiz): QuizAttempt
    {
        if (! $open->rule('watch_leaving') && ! ($open->rule('full_screen') && $kind === LeaveKind::FullScreen)) {
            return $open;
        }

        $away = $open->leaves()->whereNull('returned_at')->first();
        $count = $open->leaves()->count();

        // Still away: one way out often sends several signals, such as another tab and the end of full screen.
        if ($away !== null) {
            if ($kind->isOver()) {
                $away->forceFill(['returned_at' => now()])->save();
            }

            return $open;
        }

        if ($count < self::MAX_LEAVES) {
            (new QuizLeave)->forceFill(['quiz_attempt_id' => $open->id, 'kind' => $kind, 'left_at' => now(), 'returned_at' => $kind->isOver() ? now() : null])->save();
        }

        if ($open->rule('max_leaves') === null || $count + 1 < $open->rule('max_leaves')) {
            return $open;
        }

        $open->forceFill(['ended_by_leaving' => true]);

        return $this->handIn($open, $enrollment, $quiz);
    }

    /** @throws ValidationException */
    private function refuseOtherDevice(QuizAttempt $open, ?string $device): void
    {
        if (! $open->isOn($device)) {
            throw ValidationException::withMessages(['quiz' => 'The quiz was opened on another device. This answer was not kept.']);
        }
    }

    /** @return Builder<QuizAttempt> */
    private function attempts(Enrollment $enrollment, Quiz $quiz): Builder
    {
        return QuizAttempt::query()->where('enrollment_id', $enrollment->id)->where('quiz_id', $quiz->id);
    }

    /**
     * The questions of a new attempt. They and their options are numbered in the order shown, so the
     * numbers say nothing about the right answer.
     *
     * @return list<array{id: int, type: string, text: string, options: list<array{id: int, text: string, correct: bool}>}>
     */
    private function draw(Quiz $quiz, Enrollment $enrollment): array
    {
        $questions = $quiz->questions()->get();

        if ($quiz->questions_per_attempt !== null) {
            // Those that this person has seen least often come first.
            $seen = $quiz->new_questions_first
                ? $this->attempts($enrollment, $quiz)->get()->flatMap(fn (QuizAttempt $attempt): array => array_column($attempt->questions, 'text'))->countBy()
                : collect();
            $questions = $questions->shuffle()->sortBy(fn (QuizQuestion $question): int => $seen->get($question->text, 0))->take($quiz->questions_per_attempt)->sortBy('position');
        }

        return ($quiz->shuffle ? $questions->shuffle() : $questions)->values()->map(function (QuizQuestion $question, int $index) use ($quiz): array {
            $options = collect($question->options);
            // "True, False" stays in that order.
            $options = $quiz->shuffle && $question->type !== QuestionType::TrueFalse ? $options->shuffle() : $options;

            return ['id' => $index + 1, 'type' => $question->type->value, 'text' => $question->text, 'options' => $options->values()->map(fn (array $option, int $key): array => ['id' => $key + 1, ...$option])->all()];
        })->all();
    }

    /**
     * Only questions and options that this attempt has, and without going back only the question at hand.
     *
     * @param  array<array-key, mixed>  $answers
     * @return array<int, list<int>>
     */
    private function known(QuizAttempt $attempt, array $answers): array
    {
        $known = [];

        foreach ($attempt->questions as $question) {
            if (array_key_exists($question['id'], $answers) && (! $attempt->rule('no_going_back') || $question['id'] === $attempt->position)) {
                $chosen = array_map(intval(...), array_filter((array) $answers[$question['id']], is_numeric(...)));
                $known[$question['id']] = array_values(array_intersect(array_column($question['options'], 'id'), $chosen));
            }
        }

        return $known;
    }
}
