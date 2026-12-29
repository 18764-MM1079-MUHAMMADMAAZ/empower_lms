<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Quizzes\Actions\TakeQuiz;
use App\Modules\Quizzes\Enums\QuestionType;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Services\AttemptLimit;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The quiz of a lesson. What the browser holds is only what was chosen; see TakeQuiz for the rest. */
new class extends Component
{
    #[Locked]
    public int $enrollmentId;

    #[Locked]
    public int $lessonId;

    /** @var array<int, string|list<string>> the chosen options by question */
    public array $answers = [];

    public function mount(): void
    {
        $this->fill(['answers' => $this->chosen($this->open())]);
    }

    public function start(TakeQuiz $quiz): void
    {
        $this->resetErrorBag();
        $attempt = $quiz->start(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId);
        $this->answers = $this->chosen($attempt->isOpen() ? $attempt : null);
    }

    /** Each choice is kept at once, so nothing is lost when the page or the time ends. */
    public function updatedAnswers(): void
    {
        $this->resetErrorBag();
        $this->after(app(TakeQuiz::class)->answer(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, $this->answers));
    }

    public function handIn(TakeQuiz $quiz): void
    {
        $this->resetErrorBag();
        $this->after($quiz->answer(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, $this->answers, handIn: true));
    }

    private function after(QuizAttempt $attempt): void
    {
        if (! $attempt->isOpen()) {
            $this->answers = [];
            $this->dispatch('quiz-handed-in');
        }
    }

    private function company(): Company
    {
        return app(CompanyContext::class)->current() ?? abort(403);
    }

    private function open(): ?QuizAttempt
    {
        return $this->attempts()->first(fn (QuizAttempt $attempt): bool => $attempt->isOpen());
    }

    /** @return \Illuminate\Support\Collection<int, QuizAttempt> newest first */
    private function attempts(): \Illuminate\Support\Collection
    {
        $enrollment = app(CourseEntry::class)->enrollments(auth()->user(), $this->company())->findOrFail($this->enrollmentId);

        return QuizAttempt::query()->where('enrollment_id', $enrollment->id)->whereRelation('quiz', 'lesson_id', $this->lessonId)->latest('number')->get();
    }

    /** @return array<int, string|list<string>> as the form fields want them */
    private function chosen(?QuizAttempt $attempt): array
    {
        $answers = [];

        foreach ($attempt?->questionsShown() ?? [] as $question) {
            $chosen = array_map(strval(...), $attempt->answers[$question['id']] ?? []);
            $answers[$question['id']] = $question['type'] === QuestionType::Multiple->value ? $chosen : ($chosen[0] ?? '');
        }

        return $answers;
    }

    public function render(CourseEntry $entry, AttemptLimit $limit): View
    {
        $company = $this->company();
        $enrollment = $entry->enrollments(auth()->user(), $company)->with('course')->findOrFail($this->enrollmentId);
        $isClosed = isset($entry->closed(auth()->user(), $company, collect([$enrollment]))[$enrollment->id]);
        $quiz = $isClosed ? null : Quiz::query()->withCount('questions')->whereRelation('lesson', 'course_id', $enrollment->course_id)->where('lesson_id', $this->lessonId)->firstOrFail();
        $attempts = $isClosed ? collect() : $this->attempts();
        $open = $attempts->first(fn (QuizAttempt $attempt): bool => $attempt->isOpen());
        $ended = $attempts->reject(fn (QuizAttempt $attempt): bool => $attempt->isOpen());

        return $this->view([
            'quiz' => $quiz,
            'questions' => $open?->questionsShown() ?? [],
            // From the server's clock; the one of the computer may be wrong.
            'secondsLeft' => $open?->expires_at === null ? null : max(0, (int) now()->diffInSeconds($open->expires_at)),
            'attemptId' => $open?->id,
            'ended' => $ended,
            'last' => $ended->first(),
            'isPassed' => $ended->contains('passed', true),
            'left' => $quiz === null ? 0 : $limit->left($quiz, $enrollment->id),
        ]);
    }
};
?>

<div class="flex flex-col gap-5">
    @error('quiz')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
    @error('lesson')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror

    @if ($quiz === null)
        <x-ui.alert tone="warning">This quiz cannot be opened right now.</x-ui.alert>
    @elseif ($questions !== [])
        @if ($secondsLeft !== null)
            <div wire:key="time-{{ $attemptId }}" wire:ignore class="sticky top-16 z-10 flex justify-between rounded-lg bg-info-soft px-4 py-2 text-sm font-semibold text-info"
                x-data="{ end: Date.now() + {{ $secondsLeft }} * 1000, left: {{ $secondsLeft }}, timer: null, tick() { this.left = Math.max(0, Math.ceil((this.end - Date.now()) / 1000)); if (this.left === 0) { clearInterval(this.timer); $wire.handIn() } }, destroy() { clearInterval(this.timer) } }"
                x-init="timer = setInterval(() => tick(), 1000)">
                <span>Time left</span><span role="timer" x-text="Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0')"></span>
            </div>
        @endif

        <form wire:submit="handIn" wire:key="attempt-{{ $attemptId }}" class="flex flex-col gap-6">
            @foreach ($questions as $question)
                @php($isMultiple = $question['type'] === QuestionType::Multiple->value)
                <fieldset class="flex min-w-0 flex-col gap-2" wire:key="question-{{ $attemptId }}-{{ $question['id'] }}">
                    <legend class="mb-1 font-semibold whitespace-pre-line text-navy">{{ $loop->iteration }}. {{ $question['text'] }}</legend>
                    @if ($isMultiple)<p class="text-xs text-empower-subtle">Choose all that are right.</p>@endif
                    @foreach ($question['options'] as $option)
                        <label class="flex min-h-10 items-center gap-3 rounded-lg border border-empower-border px-3 py-2 text-sm hover:bg-page has-checked:border-accent-dark has-checked:bg-page">
                            <input type="{{ $isMultiple ? 'checkbox' : 'radio' }}" name="question-{{ $question['id'] }}" value="{{ $option['id'] }}" wire:model.live="answers.{{ $question['id'] }}" class="size-4 shrink-0 accent-navy">
                            <span class="min-w-0 break-words">{{ $option['text'] }}</span>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit">Hand in</x-ui.button>
                <span class="text-xs text-empower-subtle">Your answers are kept as you choose them. A question without an answer counts as wrong.</span>
            </div>
        </form>
    @else
        @if ($last !== null)
            <x-ui.alert :tone="$isPassed ? 'success' : 'warning'" :title="$isPassed ? 'You passed this quiz' : 'Not passed yet'">
                Your last result: {{ $last->score_percent }}% ({{ $last->correct }} of {{ count($last->questions) }} right). Needed: {{ $last->pass_percent }}%.
            </x-ui.alert>
        @endif

        @unless ($isPassed)
            <ul class="flex flex-col gap-1 text-sm">
                <li>{{ trans_choice('{1} 1 question|[2,*] :count questions', $quiz->questions_per_attempt === null ? $quiz->questions_count : min($quiz->questions_per_attempt, $quiz->questions_count)) }}</li>
                <li>You need {{ $quiz->pass_percent }}% to pass.</li>
                @if ($quiz->time_limit_minutes !== null)<li>You have {{ trans_choice('{1} 1 minute|[2,*] :count minutes', $quiz->time_limit_minutes) }}. The time runs on when you leave the page.</li>@endif
                <li>{{ $left === null ? 'You can try as often as you like.' : 'Attempts left: '.$left }}</li>
            </ul>
            @if ($left === 0)
                <p class="text-sm">You have no attempts left. Your practice can allow another one.</p>
            @else
                <div><x-ui.button wire:click="start">{{ $last === null ? 'Start the quiz' : 'Try again' }}</x-ui.button></div>
            @endif
        @endunless

        @if ($last !== null)
            <details class="text-sm">
                <summary class="cursor-pointer font-medium text-accent-dark">Your last answers</summary>
                <ol class="mt-3 flex flex-col gap-3">
                    @foreach ($last->questionsShown() as $question)
                        @php($isRight = $last->results()[$question['id']])
                        <li class="flex items-start justify-between gap-3 border-b border-empower-border pb-3">
                            <span class="min-w-0"><span class="font-medium">{{ $question['text'] }}</span>
                                <span class="block text-empower-subtle">{{ collect($question['options'])->whereIn('id', $last->answers[$question['id']] ?? [])->pluck('text')->join(', ') ?: 'No answer' }}</span></span>
                            <x-ui.badge :tone="$isRight ? 'success' : 'danger'">{{ $isRight ? 'Right' : 'Wrong' }}</x-ui.badge>
                        </li>
                    @endforeach
                </ol>
            </details>
            <x-ui.table caption="Your attempts">
                <x-slot:head><th scope="col">Attempt</th><th scope="col">Handed in</th><th scope="col">Score</th><th scope="col">Result</th></x-slot:head>
                @foreach ($ended as $attempt)
                    <tr wire:key="ended-{{ $attempt->id }}"><td>{{ $attempt->number }}</td><td class="whitespace-nowrap">{{ $attempt->submitted_at->format('M j, Y') }}</td><td>{{ $attempt->score_percent }}%</td><td><x-ui.badge :tone="$attempt->passed ? 'success' : 'warning'">{{ $attempt->passed ? 'Passed' : 'Not passed' }}</x-ui.badge></td></tr>
                @endforeach
            </x-ui.table>
        @endif
    @endif
</div>
