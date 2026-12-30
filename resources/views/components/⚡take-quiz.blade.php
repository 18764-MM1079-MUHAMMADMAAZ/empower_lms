<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Quizzes\Actions\TakeQuiz;
use App\Modules\Quizzes\Enums\LeaveKind;
use App\Modules\Quizzes\Enums\QuestionType;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Services\AttemptLimit;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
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

    /** The page was opened while the quiz was running, so somebody had left it. */
    #[Locked]
    public bool $isResumed = false;

    public bool $hasPromised = false;

    public function mount(): void
    {
        $open = $this->open();
        $this->isResumed = $open !== null;
        $this->goOn($open);
    }

    public function start(TakeQuiz $quiz): void
    {
        $this->resetErrorBag();
        $this->begin($quiz->start(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, $this->hasPromised, $this->device()));
    }

    /** Goes on here with a quiz that is open on another device. */
    public function takeOver(TakeQuiz $quiz): void
    {
        $this->resetErrorBag();
        $this->begin($quiz->start(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, device: $this->device(), takesOver: true));
    }

    /** The browser says how the quiz was left. What follows from it is decided by TakeQuiz. */
    public function left(string $kind, TakeQuiz $quiz): void
    {
        $this->after($quiz->leave(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, LeaveKind::tryFrom($kind) ?? LeaveKind::Window, $this->device()));
    }

    public function returned(TakeQuiz $quiz): void
    {
        $this->after($quiz->comeBack(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId));
    }

    public function resumed(TakeQuiz $quiz): void
    {
        if ($this->isResumed) {
            $this->isResumed = false;
            $this->after($quiz->leave(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, LeaveKind::Page, $this->device()));
        }
    }

    /** To the next question. One without an answer is skipped by this, and listed at the end. */
    public function next(TakeQuiz $quiz): void
    {
        $this->resetErrorBag();
        $attempt = $quiz->moveOn(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, $this->step, $this->device());
        $this->after($attempt);

        if (! $attempt->isOpen()) {
            return;
        }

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
        $this->after(app(TakeQuiz::class)->answer(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, $this->answers, device: $this->device()));
    }

    public function handIn(TakeQuiz $quiz): void
    {
        $this->resetErrorBag();
        $this->after($quiz->answer(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId, $this->answers, handIn: true, device: $this->device()));
    }

    private function begin(QuizAttempt $attempt): void
    {
        [$this->isResumed, $this->hasPromised] = [false, false];
        $this->goOn($attempt->isOpen() ? $attempt : null);
        $this->after($attempt);
        $this->dispatch('question-shown');
    }

    /** What tells this device from others. It never reaches the page. */
    private function device(): string
    {
        if (! session()->has('quiz_device')) {
            session()->put('quiz_device', Str::random(40));
        }

        return session('quiz_device');
    }

    private function after(QuizAttempt $attempt): void
    {
        if (! $attempt->isOpen()) {
            $this->answers = [];
            $this->dispatch('quiz-handed-in');

            // Confetti, only now and not each time the page is opened: resources/js/confetti.js.
            if ($attempt->passed && Enrollment::query()->whereKey($attempt->enrollment_id)->where('status', EnrollmentStatus::Completed)->exists()) {
                $this->dispatch('course-passed');
            }
        }
    }

    private function show(int $step): void
    {
        $this->resetErrorBag();
        $open = $this->open();
        // Without going back, the server knows where someone is.
        $this->step = $open?->rule('no_going_back') ? $open->position : max(1, min($step, count($this->answers) + 1));
        $this->dispatch('question-shown');
    }

    /** Where somebody starts, or left off. */
    private function goOn(?QuizAttempt $attempt): void
    {
        $this->answers = $this->chosen($attempt);
        $isForwardOnly = (bool) $attempt?->rule('no_going_back');
        $this->isReturning = ! $isForwardOnly && array_filter($this->answers) !== [];
        $this->step = $isForwardOnly ? $attempt->position : $this->unansweredAfter(0);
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

        $isElsewhere = $open !== null && ! $open->isOn($this->device());

        return $this->view([
            'open' => $open,
            'isElsewhere' => $isElsewhere,
            'leaves' => $open === null ? 0 : $open->leaves()->count(),
            'opensAt' => $quiz === null ? null : $limit->opensAt($quiz, $enrollment->id),
            'quiz' => $quiz,
            'questions' => $questions = $isElsewhere ? [] : $open?->questionsShown() ?? [],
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
    @elseif ($isElsewhere)
        <x-ui.alert tone="warning" title="This quiz is open on another device">You can take it on only one device at a time. If you go on here, it stops there. Your answers so far are kept{{ $open->expires_at === null ? '' : ', and the time runs on' }}.</x-ui.alert>
        <div><x-ui.button wire:click="takeOver">Go on here</x-ui.button></div>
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

        @php([$watches, $fullScreen, $noGoingBack, $maxLeaves] = [(bool) $open->rule('watch_leaving'), (bool) $open->rule('full_screen'), (bool) $open->rule('no_going_back'), $open->rule('max_leaves')])
        <div wire:key="guard-{{ $attemptId }}" wire:ignore.self x-data="quizGuard({{ Js::from(['watches' => $watches, 'needsFullScreen' => $fullScreen, 'isResumed' => $isResumed]) }})">
        <div x-cloak x-show="reason !== null" role="alert" class="flex flex-col items-start gap-4 rounded-lg border border-warning-mark bg-page p-5">
            <div class="flex flex-col gap-1">
                <p class="text-lg font-semibold text-navy" x-text="{ begin: 'This quiz is taken in full screen', full_screen: 'You left full screen' }[reason] ?? 'You left the quiz'"></p>
                <p x-show="reason === 'begin'" class="text-sm">Stay in full screen until you have handed in.</p>
                <div x-show="reason !== 'begin'" class="flex flex-col gap-1 text-sm">
                    <p>Stay on this page until you have handed in. Your practice can see how often you leave{{ $secondsLeft === null ? '' : ', and the time runs on' }}.</p>
                    @if ($leaves > 0)<p class="font-medium">You have left {{ trans_choice('{1} once|[2,*] :count times', $leaves) }}.@if ($maxLeaves !== null) At {{ $maxLeaves }}, the quiz is handed in as it is.@endif</p>@endif
                </div>
            </div>
            <x-ui.button x-ref="goOn" x-on:click="goOn()">Go on with the quiz</x-ui.button>
        </div>
        <div x-show="reason === null">
        {{-- The next question gets the focus, so that the keyboard and screen readers go on there. --}}
        <div class="relative print:hidden" x-data x-on:question-shown.window="setTimeout(() => $el.querySelector('[data-focus]')?.focus({ preventScroll: true }), 50)">
            @if ($question !== null && $open->rule('show_name'))
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 z-1 flex flex-wrap content-around justify-around gap-x-10 gap-y-14 overflow-hidden text-sm font-semibold whitespace-nowrap text-navy/8">
                    @for ($i = 0; $i < 24; $i++)<span class="-rotate-20">{{ auth()->user()->name }} · {{ now()->local()->format('M j, Y') }}</span>@endfor
                </div>
            @endif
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
                        @if ($noGoingBack)
                            <p class="text-xs text-empower-subtle">You cannot come back to this question.</p>
                        @else
                            <x-ui.button variant="secondary" wire:click="previous" :disabled="$step === 1">Previous question</x-ui.button>
                        @endif
                        <div class="flex flex-wrap gap-2">
                            @if ($isReturning)<x-ui.button variant="secondary" wire:click="overview">Overview</x-ui.button>@endif
                            @if ($answered[$step - 1])
                                <x-ui.button type="submit" wire:key="next">{{ $step === $total ? 'Continue' : 'Next question' }}</x-ui.button>
                            @else
                                <x-ui.button type="submit" variant="secondary" wire:key="skip">{{ $noGoingBack ? 'Go on without an answer' : 'Skip for now' }}</x-ui.button>
                            @endif
                        </div>
                    </div>
                </form>
            @else
                <div wire:key="overview-{{ $attemptId }}" class="flex flex-col gap-6">
                    <div class="flex flex-col gap-1">
                        <h2 data-focus tabindex="-1" class="text-lg leading-snug font-semibold text-navy outline-none">{{ $done === $total ? 'You have answered every question' : trans_choice('{1} 1 question has no answer yet|[2,*] :count questions have no answer yet', $total - $done) }}</h2>
                        <p class="text-sm text-empower-subtle">{{ $noGoingBack ? 'That was the last question. Hand in to see your result.' : ($done === $total ? 'Hand in to see your result, or select a question to change your answer.' : 'A question without an answer counts as wrong. You see your result after you hand in.') }}</p>
                    </div>
                    @unless ($noGoingBack)
                    <ol class="flex flex-wrap gap-2">
                        @foreach ($answered as $index => $isAnswered)
                            <li wire:key="number-{{ $index }}"><button type="button" wire:click="goTo({{ $index + 1 }})" @class(['size-11 rounded-lg border text-sm font-semibold tabular-nums', $isAnswered ? 'border-navy bg-info-soft text-navy hover:bg-page' : 'border-dashed border-empower-field bg-white text-empower-text hover:bg-page'])><span class="sr-only">Question </span>{{ $index + 1 }}<span class="sr-only">, {{ $isAnswered ? 'answered' : 'no answer yet' }}</span></button></li>
                        @endforeach
                    </ol>
                    @if ($done < $total)
                        <p class="-mt-3 text-xs text-empower-subtle" aria-hidden="true">Filled: answered. Dashed: no answer yet.</p>
                    @endif
                    @endunless
                    <div class="flex flex-wrap items-center gap-2 border-t border-empower-border pt-5">
                        @if ($done < $total)
                            @unless ($noGoingBack)<x-ui.button wire:click="answerSkipped">Answer skipped questions</x-ui.button>@endunless
                            <x-ui.button :variant="$noGoingBack ? 'primary' : 'secondary'" x-on:click="$dispatch('open-modal', { name: 'hand-in' })">Hand in anyway</x-ui.button>
                        @else
                            <x-ui.button wire:click="handIn">Hand in</x-ui.button>
                        @endif
                    </div>
                    {{-- Not the browser's own question: that would look like leaving the quiz. --}}
                    <x-ui.confirm name="hand-in" title="Hand in now?" action="handIn" confirm-label="Hand in" variant="primary">
                        <p>{{ trans_choice('{1} 1 question has no answer and counts|[2,*] :count questions have no answer and count', max(1, $total - $done)) }} as wrong.</p>
                    </x-ui.confirm>
                </div>
            @endif
        </div>
        </div>
        </div>
    @else
        @if ($last !== null)
            <x-ui.alert :tone="$isPassed ? 'success' : 'warning'" :title="$isPassed ? 'You passed this quiz' : 'Not passed yet'">
                Your last result: {{ $last->score_percent }}% ({{ $last->correct }} of {{ count($last->questions) }} right). Needed: {{ $last->pass_percent }}%.
                @if ($last->ended_by_leaving) It was handed in because you left the quiz too often.@endif
            </x-ui.alert>
        @endif

        @unless ($isPassed)
            <ul class="flex flex-col gap-1 text-sm">
                <li>{{ trans_choice('{1} 1 question|[2,*] :count questions', $quiz->questions_per_attempt === null ? $quiz->questions_count : min($quiz->questions_per_attempt, $quiz->questions_count)) }}</li>
                <li>They come one at a time. {{ $quiz->no_going_back ? 'You cannot go back to a question.' : 'You can skip one and answer it at the end.' }}</li>
                <li>You need {{ $quiz->pass_percent }}% to pass. You see the result after you hand in.</li>
                <li>The questions and answers cannot be copied or printed.</li>
                @if ($quiz->watch_leaving)<li>Stay on the page. Your practice sees how often and how long you leave it for another tab, window or app.@if ($quiz->max_leaves !== null) After {{ trans_choice('{1} 1 time|[2,*] :count times', $quiz->max_leaves) }} the quiz is handed in as it is.@endif</li>@endif
                @if ($quiz->full_screen)<li>The quiz opens in full screen, if your device can do that.</li>@endif
                @if ($quiz->one_device)<li>You can take it on only one device at a time.</li>@endif
                @if ($quiz->retry_wait_hours !== null)<li>If you do not pass, you can try again after {{ trans_choice('{1} 1 hour|[2,*] :count hours', $quiz->retry_wait_hours) }}.</li>@endif
                @if ($quiz->time_limit_minutes !== null)<li>You have {{ trans_choice('{1} 1 minute|[2,*] :count minutes', $quiz->time_limit_minutes) }}. The time runs on when you leave the page.</li>@endif
                <li>{{ $left === null ? 'You can try as often as you like.' : 'Attempts left: '.$left }}</li>
            </ul>
            @if ($left === 0)
                <p class="text-sm">You have no attempts left. Your practice can allow another one.</p>
            @elseif ($opensAt !== null)
                <p class="text-sm font-medium">You can try again {{ $opensAt->diffForHumans() }}.</p>
            @else
                @if ($quiz->needs_statement)
                    <div class="flex flex-col gap-1">
                        <x-ui.choice wire:model="hasPromised" title="I will answer this quiz on my own" text="Without help from other people, notes, websites or AI tools." />
                        <x-ui.error name="hasPromised" class="pl-7" />
                    </div>
                @endif
                {{-- Browsers allow full screen only at once after a click. --}}
                <div><x-ui.button wire:click="start" x-data="{ asksFullScreen: {{ Js::from($quiz->full_screen) }}, needsPromise: {{ Js::from($quiz->needs_statement) }} }" x-on:click="asksFullScreen && (! needsPromise || $wire.hasPromised) && document.documentElement.requestFullscreen?.().catch(() => {})">{{ $last === null ? 'Start the quiz' : 'Try again' }}</x-ui.button></div>
            @endif
        @endunless

        @if ($last !== null)
            <x-ui.table caption="Your attempts">
                <x-slot:head><th scope="col">Attempt</th><th scope="col">Handed in</th><th scope="col">Score</th><th scope="col">Result</th></x-slot:head>
                @foreach ($ended as $attempt)
                    <tr wire:key="ended-{{ $attempt->id }}"><td>{{ $attempt->number }}</td><td class="whitespace-nowrap">{{ $attempt->submitted_at->local()->format('M j, Y') }}</td><td>{{ $attempt->score_percent }}%</td><td><x-ui.badge :tone="$attempt->passed ? 'success' : 'warning'">{{ $attempt->passed ? 'Passed' : 'Not passed' }}</x-ui.badge></td></tr>
                @endforeach
            </x-ui.table>
        @endif
    @endif
</div>
