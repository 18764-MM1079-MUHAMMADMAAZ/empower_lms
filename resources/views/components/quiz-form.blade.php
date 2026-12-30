@props(['quiz'])

@php
    use App\Modules\Quizzes\Enums\QuestionType;
    use App\Modules\Quizzes\Services\QuizWriter;
@endphp

{{-- Part of the lesson form of course-content, which holds the values in its "quiz" property. --}}
<div class="flex flex-col gap-5">
    <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.field name="quiz.pass_percent" label="Needed to pass (%)" required><x-ui.input name="quiz.pass_percent" type="number" min="1" max="100" wire:model="quiz.pass_percent" /></x-ui.field>
        <x-ui.field name="quiz.max_attempts" label="Attempts" hint="Empty: no limit"><x-ui.input name="quiz.max_attempts" type="number" min="1" max="100" wire:model="quiz.max_attempts" /></x-ui.field>
        <x-ui.field name="quiz.time_limit_minutes" label="Time limit (minutes)" hint="Empty: no limit"><x-ui.input name="quiz.time_limit_minutes" type="number" min="1" max="600" wire:model="quiz.time_limit_minutes" /></x-ui.field>
        <x-ui.field name="quiz.questions_per_attempt" label="Questions per attempt" hint="Drawn at random. Empty: all"><x-ui.input name="quiz.questions_per_attempt" type="number" min="1" wire:model="quiz.questions_per_attempt" /></x-ui.field>
    </div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="quiz.shuffle" class="size-4 accent-navy"> Mix the order of questions and answers for each attempt</label>

    <details class="group rounded-lg border border-empower-border" wire:ignore.self>
        <summary class="flex min-h-11 cursor-pointer list-none items-center gap-3 rounded-lg px-4 py-2 hover:bg-page [&::-webkit-details-marker]:hidden">
            <span class="min-w-0 grow"><span class="block text-sm font-semibold text-navy">Taking the quiz without help</span><span class="block text-xs text-empower-subtle">These make it harder to look answers up. None of them can stop a second phone or a colleague.</span></span>
            <span class="shrink-0 text-xs font-medium tabular-nums" x-data x-text="{{ Js::from(array_keys(QuizWriter::SWITCHES)) }}.filter((name) => $wire.quiz[name]).length + ' of {{ count(QuizWriter::SWITCHES) }} on'"></span>
            <svg class="size-4 shrink-0 text-empower-subtle transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
        </summary>
        <div class="flex flex-col gap-5 border-t border-empower-border p-4" role="group" aria-label="Taking the quiz without help">
            <div class="grid gap-x-8 gap-y-4 md:grid-cols-2">
                @foreach ([
                    'watch_leaving' => ['Warn and record when someone leaves the quiz', 'Another tab, window or app covers the question. Practice Admins see how often and how long.'],
                    'show_name' => ['Show the learner\'s name across the questions', 'Faint, so that a screenshot tells who took it.'],
                    'full_screen' => ['Take it in full screen', 'No other window can be read next to the quiz. Leaving full screen covers the question. Devices that cannot do it, such as iPhones, go on without.'],
                    'no_going_back' => ['No going back', 'A question is closed once someone goes on. Skipped ones cannot be answered later.'],
                    'one_device' => ['Only on one device at a time', 'Going on elsewhere closes it on the first device.'],
                    'needs_statement' => ['Ask for a promise before the start', '"I will answer on my own, without help."'],
                    'new_questions_first' => ['Other questions at the next attempt', 'Needs more questions than are drawn for an attempt.'],
                ] as $name => [$title, $text])
                    <x-ui.choice wire:key="rule-{{ $name }}" wire:model="quiz.{{ $name }}" :$title :$text />
                @endforeach
            </div>
            <div class="grid items-start gap-4 sm:grid-cols-2">
                <x-ui.field name="quiz.max_leaves" label="Hand in after leaving this many times" hint="For this quiz only. Empty: only warn. A call or a pop-up can count as leaving too."><x-ui.input name="quiz.max_leaves" type="number" min="1" max="100" wire:model="quiz.max_leaves" /></x-ui.field>
                <x-ui.field name="quiz.retry_wait_hours" label="Hours to wait before the next attempt" hint="Empty: at once. An attempt you allow needs no waiting."><x-ui.input name="quiz.retry_wait_hours" type="number" min="1" max="720" wire:model="quiz.retry_wait_hours" /></x-ui.field>
            </div>
        </div>
    </details>

    <x-ui.error name="quiz.questions" />

    @foreach ($quiz['questions'] ?? [] as $index => $question)
        @php($type = QuestionType::tryFrom($question['type']) ?? QuestionType::Single)
        <fieldset class="flex flex-col gap-3 rounded-xl border border-empower-border p-4" wire:key="question-{{ $index }}-{{ $type->value }}">
            <legend class="px-1 text-sm font-semibold text-navy">Question {{ $index + 1 }}</legend>
            <div class="grid items-start gap-4 md:grid-cols-[minmax(0,1fr)_14rem]">
                <x-ui.field name="quiz.questions.{{ $index }}.text" label="Question" required><x-ui.textarea name="quiz.questions.{{ $index }}.text" rows="2" maxlength="2000" wire:model="quiz.questions.{{ $index }}.text" /></x-ui.field>
                <x-ui.field name="quiz.questions.{{ $index }}.type" label="Kind of question">
                    <x-ui.select name="quiz.questions.{{ $index }}.type" wire:model.live="quiz.questions.{{ $index }}.type">
                        @foreach (QuestionType::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
            </div>

            <div class="grid gap-x-6 gap-y-2 lg:grid-cols-2" role="group" aria-label="Answers of question {{ $index + 1 }}">
                <p class="text-xs text-empower-subtle lg:col-span-2">Mark what is right.</p>
                @foreach ($type === QuestionType::TrueFalse ? ['True', 'False'] : $question['options'] as $number => $text)
                    <div class="flex min-w-0 items-start gap-3" wire:key="option-{{ $index }}-{{ $number }}">
                        @if ($type === QuestionType::Multiple)
                            <input type="checkbox" value="{{ $number }}" wire:model="quiz.questions.{{ $index }}.many" class="mt-2.5 size-4 shrink-0 accent-navy" aria-label="Answer {{ $number + 1 }} is right">
                        @else
                            <input type="radio" name="right-{{ $index }}" value="{{ $number }}" wire:model="quiz.questions.{{ $index }}.one" class="mt-2.5 size-4 shrink-0 accent-navy" aria-label="Answer {{ $number + 1 }} is right">
                        @endif
                        @if ($type === QuestionType::TrueFalse)
                            <span class="pt-2 text-sm">{{ $text }}</span>
                        @else
                            <div class="min-w-0 grow">
                                <x-ui.input name="quiz.questions.{{ $index }}.options.{{ $number }}" maxlength="500" wire:model="quiz.questions.{{ $index }}.options.{{ $number }}" aria-label="Answer {{ $number + 1 }}" />
                                <x-ui.error name="quiz.questions.{{ $index }}.options.{{ $number }}" class="pt-1" />
                            </div>
                            @if (count($question['options']) > 2)<x-ui.icon-button icon="remove" label="Remove answer {{ $number + 1 }}" wire:click="removeOption({{ $index }}, {{ $number }})" />@endif
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                @if ($type !== QuestionType::TrueFalse && count($question['options']) < QuizWriter::MAX_OPTIONS)<x-ui.button variant="secondary" is-small wire:click="addOption({{ $index }})">Add an answer</x-ui.button>@endif
                <div class="ml-auto flex">
                    @if (! $loop->first || ! $loop->last)
                        <x-ui.icon-button icon="up" label="Move question {{ $index + 1 }} up" wire:click="moveQuestion({{ $index }}, -1)" :disabled="$loop->first" />
                        <x-ui.icon-button icon="down" label="Move question {{ $index + 1 }} down" wire:click="moveQuestion({{ $index }}, 1)" :disabled="$loop->last" />
                        <x-ui.icon-button icon="remove" label="Remove question {{ $index + 1 }}" wire:click="removeQuestion({{ $index }})" />
                    @endif
                </div>
            </div>
        </fieldset>
    @endforeach

    @if (count($quiz['questions'] ?? []) < QuizWriter::MAX_QUESTIONS)
        <div><x-ui.button variant="secondary" wire:click="addQuestion">Add a question</x-ui.button></div>
    @endif
</div>
