<?php

namespace App\Modules\Quizzes\Services;

use App\Modules\Courses\Models\Lesson;
use App\Modules\Quizzes\Enums\QuestionType;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizQuestion;
use App\Modules\Quizzes\Models\QuizSetting;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checks and saves what an editor filled in for a quiz. ManageContent calls it.
 *
 * @phpstan-type Form array{pass_percent: mixed, max_attempts: mixed, time_limit_minutes: mixed, questions_per_attempt: mixed, shuffle: mixed, questions: list<array{type: string, text: string, options: list<string>, one: string, many: list<string>}>}
 */
class QuizWriter
{
    public const int MAX_QUESTIONS = 100;

    public const int MAX_OPTIONS = 10;

    /** The rules that can be switched on and off, with what a new quiz has. Imported quizzes get the same. */
    public const array SWITCHES = ['watch_leaving' => true, 'full_screen' => false, 'show_name' => true, 'no_going_back' => false, 'one_device' => false, 'needs_statement' => false, 'new_questions_first' => false];

    /** @return array{type: string, text: string, options: list<string>, one: string, many: list<string>} */
    public function emptyQuestion(): array
    {
        // "one" is the right option of a question with one right answer, "many" those of one with several.
        return ['type' => QuestionType::Single->value, 'text' => '', 'options' => ['', ''], 'one' => '', 'many' => []];
    }

    /** @return Form what the form starts with */
    public function form(?Quiz $quiz): array
    {
        if ($quiz === null) {
            return ['pass_percent' => '80', 'max_attempts' => '', 'time_limit_minutes' => '', 'questions_per_attempt' => '', 'shuffle' => true, ...self::SWITCHES, 'max_leaves' => (string) QuizSetting::current()->max_leaves, 'retry_wait_hours' => '', 'questions' => [$this->emptyQuestion()]];
        }

        return [
            'pass_percent' => (string) $quiz->pass_percent,
            'max_attempts' => (string) $quiz->max_attempts,
            'time_limit_minutes' => (string) $quiz->time_limit_minutes,
            'questions_per_attempt' => (string) $quiz->questions_per_attempt,
            'shuffle' => $quiz->shuffle,
            ...$quiz->only(array_keys(self::SWITCHES)),
            'max_leaves' => (string) $quiz->max_leaves,
            'retry_wait_hours' => (string) $quiz->retry_wait_hours,
            'questions' => $quiz->questions()->get()->map(function (QuizQuestion $question): array {
                $right = array_map(strval(...), array_keys(array_filter(array_column($question->options, 'correct'))));

                return ['type' => $question->type->value, 'text' => $question->text, 'options' => array_column($question->options, 'text'), 'one' => $right[0] ?? '', 'many' => $right];
            })->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array{settings: array<string, int|bool|null>, questions: list<array{type: QuestionType, text: string, options: list<array{text: string, correct: bool}>}>}
     *
     * @throws ValidationException
     */
    public function check(array $form): array
    {
        // A number of only spaces is an empty one, not 0.
        $form = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $form);
        // An import says nothing about these.
        $form += [...self::SWITCHES, 'max_leaves' => QuizSetting::current()->max_leaves];
        $trueFalse = fn (mixed $type): bool => $type === QuestionType::TrueFalse->value;

        foreach (is_array($form['questions'] ?? null) ? $form['questions'] : [] as $index => $question) {
            if (is_array($question) && $trueFalse($question['type'] ?? null)) {
                $form['questions'][$index]['options'] = ['True', 'False'];
            }
        }

        $data = Validator::make(['quiz' => $form], [
            'quiz.pass_percent' => ['required', 'integer', 'between:1,100'],
            'quiz.max_attempts' => ['nullable', 'integer', 'between:1,100'],
            'quiz.time_limit_minutes' => ['nullable', 'integer', 'between:1,600'],
            'quiz.questions_per_attempt' => ['nullable', 'integer', 'min:1', 'max:'.count(is_array($form['questions'] ?? null) ? $form['questions'] : [])],
            'quiz.shuffle' => ['boolean'],
            ...collect(self::SWITCHES)->mapWithKeys(fn (bool $isOn, string $name): array => ["quiz.{$name}" => ['boolean']])->all(),
            'quiz.max_leaves' => ['nullable', 'integer', 'between:1,100'],
            'quiz.retry_wait_hours' => ['nullable', 'integer', 'between:1,720'],
            'quiz.questions' => ['required', 'array', 'list', 'max:'.self::MAX_QUESTIONS],
            'quiz.questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'quiz.questions.*.text' => ['required', 'string', 'max:2000'],
            'quiz.questions.*.options' => ['required', 'array', 'list', 'between:2,'.self::MAX_OPTIONS],
            'quiz.questions.*.options.*' => ['required', 'string', 'max:500'],
            'quiz.questions.*.one' => ['nullable', 'string'],
            'quiz.questions.*.many' => ['nullable', 'array'],
            'quiz.questions.*.many.*' => ['string'],
        ], [
            'quiz.questions.required' => 'Add at least one question.',
            'quiz.questions.array' => 'Add at least one question.',
            'quiz.questions.*.type' => 'Choose the kind of this question.',
            'quiz.questions_per_attempt.max' => 'The quiz has only :max questions.',
        ], [
            'quiz.pass_percent' => 'percentage', 'quiz.max_attempts' => 'number of attempts', 'quiz.time_limit_minutes' => 'time limit',
            'quiz.max_leaves' => 'number of times', 'quiz.retry_wait_hours' => 'waiting time', 'quiz.questions_per_attempt' => 'number of questions', 'quiz.questions.*.text' => 'question', 'quiz.questions.*.options.*' => 'answer',
        ])->validate()['quiz'];

        $switches = array_map(boolval(...), array_intersect_key($data, self::SWITCHES));
        $number = fn (string $field): ?int => ($data[$field] ?? '') === '' ? null : (int) $data[$field];

        return [
            'settings' => [
                'pass_percent' => (int) $data['pass_percent'], 'max_attempts' => $number('max_attempts'), 'time_limit_minutes' => $number('time_limit_minutes'),
                'questions_per_attempt' => $number('questions_per_attempt'), 'shuffle' => (bool) ($data['shuffle'] ?? false),
                ...$switches, 'retry_wait_hours' => $number('retry_wait_hours'),
                // Without watching there is nothing to count.
                'max_leaves' => $switches['watch_leaving'] || $switches['full_screen'] ? $number('max_leaves') : null,
            ],
            'questions' => array_map($this->question(...), $data['questions'], array_keys($data['questions'])),
        ];
    }

    /**
     * @param  array{settings: array<string, int|bool|null>, questions: list<array{type: QuestionType, text: string, options: list<array{text: string, correct: bool}>}>}  $checked
     */
    public function save(Lesson $lesson, array $checked): void
    {
        $quiz = Quiz::query()->where('lesson_id', $lesson->id)->first() ?? (new Quiz)->forceFill(['lesson_id' => $lesson->id]);
        $quiz->forceFill($checked['settings'])->save();
        // Attempts hold their own copy of the questions, so nothing points to the old ones.
        $quiz->questions()->delete();

        foreach ($checked['questions'] as $index => $question) {
            (new QuizQuestion)->forceFill(['quiz_id' => $quiz->id, 'position' => $index + 1, ...$question])->save();
        }
    }

    /**
     * @param  array{type: string, text: string, options: list<string>, one?: ?string, many?: ?list<string>}  $question
     * @return array{type: QuestionType, text: string, options: list<array{text: string, correct: bool}>}
     *
     * @throws ValidationException
     */
    private function question(array $question, int $index): array
    {
        $type = QuestionType::from($question['type']);
        $right = $type === QuestionType::Multiple ? $question['many'] ?? [] : [$question['one'] ?? ''];
        $options = array_map(fn (string $text, int $option): array => ['text' => trim($text), 'correct' => in_array((string) $option, $right, true)], $question['options'], array_keys($question['options']));

        if (array_filter(array_column($options, 'correct')) === []) {
            throw ValidationException::withMessages(["quiz.questions.{$index}.text" => 'Mark the right answer of this question.']);
        }

        if (count(array_unique(array_column($options, 'text'))) < count($options)) {
            throw ValidationException::withMessages(["quiz.questions.{$index}.text" => 'Two answers of this question are the same.']);
        }

        return ['type' => $type, 'text' => trim($question['text']), 'options' => $options];
    }
}
