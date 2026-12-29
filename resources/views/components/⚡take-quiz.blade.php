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

    /** The question that is shown, from 1. One more than there are questions is the overview at the end. */
    #[Locked]
    public int $step = 1;

    /** Goes only to questions without an answer: somebody comes back to those they skipped. */
    #[Locked]
    public bool $isReturning = false;

    public function mount(): void
    {
        $this->goOn($this->open());
    }

    public function start(TakeQuiz $quiz): void
    {
        $this->resetErrorBag();
        $attempt = $quiz->start(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId);
        $this->goOn($attempt->isOpen() ? $attempt : null);
        $this->dispatch('question-shown');
    }

    /** To the next question. One without an answer is skipped by this, and listed at the end. */
    public function next(): void
    {
        $this->show($this->isReturning ? $this->unansweredAfter($this->step) : $this->step + 1);
    }

    public function previous(): void
    {
        $this->isReturning = false;
        $this->show($this->step - 1);
    }

    public function answerSkipped(): void
    {
        $this->isReturning = true;
        $this->show($this->unansweredAfter(0));
    }

    /** From the overview to one question, and back to the overview after it. */
    public function goTo(int $step): void
    {
        $this->isReturning = true;
        $this->show($step);
    }

    public function overview(): void
    {
        $this->show(count($this->answers) + 1);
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

    private function show(int $step): void
    {
        $this->resetErrorBag();
        $this->step = max(1, min($step, count($this->answers) + 1));
        $this->dispatch('question-shown');
    }

    /** Where somebody starts, or left off. */
    private function goOn(?QuizAttempt $attempt): void
    {
        $this->answers = $this->chosen($attempt);
        $this->isReturning = array_filter($this->answers) !== [];
        $this->step = $this->unansweredAfter(0);
    }

    /** The next question without an answer, or else the overview. The questions of an attempt are numbered from 1. */
    private function unansweredAfter(int $step): int
    {
        foreach ($this->answers as $number => $chosen) {
            if ($number > $step && in_array($chosen, ['', []], true)) {
                return $number;
            }
        }

        return count($this->answers) + 1;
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
            'questions' => $questions = $open?->questionsShown() ?? [],
            'question' => $questions[$this->step - 1] ?? null,
            'answered' => array_map(fn (array $question): bool => ! in_array($this->answers[$question['id']] ?? '', ['', []], true), $questions),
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

{{-- Makes it harder to hand the questions to someone else or to an AI tool. It cannot stop a screenshot, so the score never relies on it. --}}
<div class="flex flex-col gap-5 select-none" x-data x-on:copy.prevent x-on:cut.prevent x-on:contextmenu.prevent x-on:dragstart.prevent>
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

        @php([$total, $done] = [count($questions), count(array_filter($answered))])
        <div class="flex flex-col gap-2">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 text-sm">
                <p class="font-semibold text-navy">{{ $question === null ? 'Before you hand in' : "Question {$step} of {$total}" }}</p>
                <p class="text-empower-subtle">{{ $done }} answered</p>
            </div>
            <div class="h-1.5 overflow-hidden rounded-full bg-neutral-soft" aria-hidden="true"><div class="h-full rounded-full bg-accent transition-[width]" style="width: {{ round(100 * $done / $total) }}%"></div></div>
        </div>

        {{-- The next question gets the focus, so that the keyboard and screen readers go on there. --}}
        <div class="print:hidden" x-data x-on:question-shown.window="setTimeout(() => $el.querySelector('[data-focus]')?.focus({ preventScroll: true }), 50)">
            @if ($question !== null)
                @php($isMultiple = $question['type'] === QuestionType::Multiple->value)
                <form wire:submit="next" wire:key="question-{{ $attemptId }}-{{ $question['id'] }}" class="flex flex-col gap-6">
                    <fieldset class="flex min-w-0 flex-col gap-2">
                        <legend data-focus tabindex="-1" class="pb-4 text-lg leading-snug font-semibold whitespace-pre-line text-navy outline-none">{{ $question['text'] }}</legend>
                        @if ($isMultiple)<p class="text-xs text-empower-subtle">Choose all that are right.</p>@endif
                        @foreach ($question['options'] as $option)
                            <label wire:key="option-{{ $option['id'] }}" class="flex min-h-11 items-center gap-3 rounded-lg border border-empower-border px-4 py-2.5 text-sm hover:bg-page has-checked:border-navy has-checked:bg-info-soft">
                                <input type="{{ $isMultiple ? 'checkbox' : 'radio' }}" name="question-{{ $question['id'] }}" value="{{ $option['id'] }}" wire:model.live="answers.{{ $question['id'] }}" class="size-4 shrink-0 accent-navy">
                                <span class="min-w-0 break-words">{{ $option['text'] }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-empower-border pt-5">
                        <x-ui.button variant="secondary" wire:click="previous" :disabled="$step === 1">Previous question</x-ui.button>
                        <div class="flex flex-wrap gap-2">
                            @if ($isReturning)<x-ui.button variant="secondary" wire:click="overview">Overview</x-ui.button>@endif
                            @if ($answered[$step - 1])
                                <x-ui.button type="submit" wire:key="next">{{ $step === $total ? 'Continue' : 'Next question' }}</x-ui.button>
                            @else
                                <x-ui.button type="submit" variant="secondary" wire:key="skip">Skip for now</x-ui.button>
                            @endif
                        </div>
                    </div>
                </form>
            @else
                <div wire:key="overview-{{ $attemptId }}" class="flex flex-col gap-6">
                    <div class="flex flex-col gap-1">
                        <h2 data-focus tabindex="-1" class="text-lg leading-snug font-semibold text-navy outline-none">{{ $done === $total ? 'You have answered every question' : trans_choice('{1} 1 question has no answer yet|[2,*] :count questions have no answer yet', $total - $done) }}</h2>
                        <p class="text-sm text-empower-subtle">{{ $done === $total ? 'Hand in to see your result, or select a question to change your answer.' : 'A question without an answer counts as wrong. You see your result after you hand in.' }}</p>
                    </div>
                    <ol class="flex flex-wrap gap-2">
                        @foreach ($answered as $index => $isAnswered)
                            <li wire:key="number-{{ $index }}"><button type="button" wire:click="goTo({{ $index + 1 }})" @class(['size-11 rounded-lg border text-sm font-semibold tabular-nums', $isAnswered ? 'border-navy bg-info-soft text-navy hover:bg-page' : 'border-dashed border-empower-field bg-white text-empower-text hover:bg-page'])><span class="sr-only">Question </span>{{ $index + 1 }}<span class="sr-only">, {{ $isAnswered ? 'answered' : 'no answer yet' }}</span></button></li>
                        @endforeach
                    </ol>
                    @if ($done < $total)
                        <p class="-mt-3 text-xs text-empower-subtle" aria-hidden="true">Filled: answered. Dashed: no answer yet.</p>
                    @endif
                    <div class="flex flex-wrap items-center gap-2 border-t border-empower-border pt-5">
                        @if ($done < $total)
                            <x-ui.button wire:click="answerSkipped">Answer skipped questions</x-ui.button>
                            <x-ui.button variant="secondary" wire:click="handIn" wire:confirm="{{ trans_choice('{1} 1 question has no answer and counts|[2,*] :count questions have no answer and count', $total - $done) }} as wrong. Hand in now?">Hand in anyway</x-ui.button>
                        @else
                            <x-ui.button wire:click="handIn">Hand in</x-ui.button>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    @else
        @if ($last !== null)
            <x-ui.alert :tone="$isPassed ? 'success' : 'warning'" :title="$isPassed ? 'You passed this quiz' : 'Not passed yet'">
                Your last result: {{ $last->score_percent }}% ({{ $last->correct }} of {{ count($last->questions) }} right). Needed: {{ $last->pass_percent }}%.
            </x-ui.alert>
        @endif

        @unless ($isPassed)
            <ul class="flex flex-col gap-1 text-sm">
                <li>{{ trans_choice('{1} 1 question|[2,*] :count questions', $quiz->questions_per_attempt === null ? $quiz->questions_count : min($quiz->questions_per_attempt, $quiz->questions_count)) }}</li>
                <li>They come one at a time. You can skip one and answer it at the end.</li>
                <li>You need {{ $quiz->pass_percent }}% to pass. You see the result after you hand in.</li>
                <li>The questions and answers cannot be copied or printed.</li>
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
            <details class="text-sm print:hidden">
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
