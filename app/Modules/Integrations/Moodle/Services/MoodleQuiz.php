<?php

namespace App\Modules\Integrations\Moodle\Services;

use App\Modules\Quizzes\Enums\QuestionType;
use Illuminate\Support\Collection;
use RuntimeException;

/** Reads quizzes, their questions and what people answered. */
class MoodleQuiz
{
    public function __construct(private readonly MoodleSource $moodle) {}

    /** @return array<string, mixed> the form that QuizWriter checks */
    public function form(object $quiz): array
    {
        $questions = $this->questions($this->currentQuestionIds($quiz->id));
        $time = (int) $quiz->timelimit;

        return [
            'pass_percent' => $this->passPercent($quiz),
            'max_attempts' => (int) $quiz->attempts === 0 ? '' : (int) $quiz->attempts,
            'time_limit_minutes' => $time === 0 ? '' : (int) ceil($time / 60),
            'questions_per_attempt' => '',
            'shuffle' => (bool) $quiz->shuffleanswers,
            'questions' => $questions->map(function (array $question): array {
                $right = array_map(strval(...), array_keys(array_filter(array_column($question['options'], 'correct'))));

                return ['type' => $question['type']->value, 'text' => $question['text'], 'options' => array_column($question['options'], 'text'), 'one' => $right[0] ?? '', 'many' => $right];
            })->values()->all(),
        ];
    }

    /** Moodle keeps the points that are needed, the LMS a percentage. */
    public function passPercent(object $quiz): int
    {
        $needed = (float) $this->moodle->table('grade_items')->where('itemtype', 'mod')->where('itemmodule', 'quiz')->where('iteminstance', $quiz->id)->value('gradepass');

        return $needed > 0 && $quiz->grade > 0 ? min(100, max(1, (int) round(100 * $needed / $quiz->grade))) : 80;
    }

    /**
     * An attempt as the LMS keeps it: the questions and options as they were shown, and what was chosen.
     *
     * @return array{questions: list<array{id: int, type: string, text: string, options: list<array{id: int, text: string, correct: bool}>}>, answers: array<int, list<int>>}
     */
    public function attempt(object $attempt): array
    {
        $shown = $this->moodle->table('question_attempts')->where('questionusageid', $attempt->uniqueid)->orderBy('slot')->get(['id', 'questionid']);
        $data = $this->moodle->table('question_attempt_steps as s')->join('question_attempt_step_data as d', 'd.attemptstepid', '=', 's.id')
            ->whereIn('s.questionattemptid', $shown->pluck('id'))->orderBy('s.sequencenumber')->get(['s.questionattemptid', 'd.name', 'd.value'])->groupBy('questionattemptid');
        $known = $this->questions($shown->pluck('questionid')->all());
        [$questions, $answers] = [[], []];

        foreach ($shown->values() as $index => $row) {
            $question = $known[$row->questionid];
            // The last answer counts.
            $given = ($data[$row->id] ?? collect())->pluck('value', 'name');
            $order = $given->has('_order') ? array_map(intval(...), explode(',', $given['_order'])) : array_column($question['options'], 'moodle_id');
            $byId = array_column($question['options'], null, 'moodle_id');
            $options = $chosen = [];

            foreach ($order as $place => $optionId) {
                $option = $byId[$optionId] ?? throw new RuntimeException("Answer {$optionId} of question {$row->questionid} is missing.");
                $options[] = ['id' => $place + 1, 'text' => $option['text'], 'correct' => $option['correct']];

                // True/false questions keep 1 for "True" instead of a place.
                $isChosen = match (true) {
                    $question['qtype'] === 'truefalse' => $given->has('answer') && (($given['answer'] === '1') === ($option['text'] === 'True')),
                    $question['type'] === QuestionType::Multiple => ($given['choice'.$place] ?? '0') === '1',
                    default => $given->has('answer') && (int) $given['answer'] === $place,
                };

                if ($isChosen) {
                    $chosen[] = $place + 1;
                }
            }

            $questions[] = ['id' => $index + 1, 'type' => $question['type']->value, 'text' => $question['text'], 'options' => $options];
            $answers[$index + 1] = $chosen;
        }

        return ['questions' => $questions, 'answers' => $answers];
    }

    /** @return list<int> in the order of the quiz, each in its newest version */
    private function currentQuestionIds(int $quizId): array
    {
        $slots = $this->moodle->table('quiz_slots as s')->where('s.quizid', $quizId)->orderBy('s.slot')
            ->leftJoin('question_references as r', fn ($join) => $join->on('r.itemid', '=', 's.id')->where('r.component', 'mod_quiz')->where('r.questionarea', 'slot'))
            ->get(['s.slot', 'r.questionbankentryid', 'r.version']);

        return $slots->map(function (object $slot) use ($quizId): int {
            if ($slot->questionbankentryid === null) {
                throw new RuntimeException("Quiz {$quizId} draws question {$slot->slot} at random. The import does not know such quizzes.");
            }

            return (int) $this->moodle->table('question_versions')->where('questionbankentryid', $slot->questionbankentryid)
                ->when($slot->version !== null, fn ($query) => $query->where('version', $slot->version), fn ($query) => $query->where('status', 'ready'))
                ->orderByDesc('version')->value('questionid');
        })->all();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, array{type: QuestionType, qtype: string, text: string, options: list<array{moodle_id: int, text: string, correct: bool}>}> by question ID, in the given order
     */
    private function questions(array $ids): Collection
    {
        $rows = $this->moodle->table('question')->whereIn('id', $ids)->get(['id', 'qtype', 'questiontext'])->keyBy('id');
        $answers = $this->moodle->table('question_answers')->whereIn('question', $ids)->orderBy('id')->get(['id', 'question', 'answer', 'fraction'])->groupBy('question');
        $single = $this->moodle->table('qtype_multichoice_options')->whereIn('questionid', $ids)->pluck('single', 'questionid');

        return collect($ids)->mapWithKeys(function (int $id) use ($rows, $answers, $single): array {
            $row = $rows[$id];

            if (! in_array($row->qtype, ['multichoice', 'truefalse'], true)) {
                throw new RuntimeException("Question {$id} is of the kind \"{$row->qtype}\", which the import does not know.");
            }

            $options = $answers[$id]->map(fn (object $answer): array => ['moodle_id' => (int) $answer->id, 'text' => MoodleSource::text($answer->answer), 'correct' => $answer->fraction > 0])->all();
            $type = match (true) {
                array_column($options, 'text') === ['True', 'False'] => QuestionType::TrueFalse,
                $row->qtype === 'multichoice' && ! ($single[$id] ?? true) => QuestionType::Multiple,
                default => QuestionType::Single,
            };

            return [$id => ['type' => $type, 'qtype' => $row->qtype, 'text' => MoodleSource::text($row->questiontext), 'options' => $options]];
        });
    }
}
