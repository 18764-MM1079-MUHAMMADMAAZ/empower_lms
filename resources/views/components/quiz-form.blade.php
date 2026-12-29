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

    @error('quiz.questions')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror

    @foreach ($quiz['questions'] ?? [] as $index => $question)
        @php($type = QuestionType::tryFrom($question['type']) ?? QuestionType::Single)
        <fieldset class="flex flex-col gap-3 rounded-xl border border-empower-border p-4" wire:key="question-{{ $index }}-{{ $type->value }}">
            <legend class="px-1 text-sm font-semibold text-navy">Question {{ $index + 1 }}</legend>
            <x-ui.field name="quiz.questions.{{ $index }}.text" label="Question" required><x-ui.textarea name="quiz.questions.{{ $index }}.text" rows="2" maxlength="2000" wire:model="quiz.questions.{{ $index }}.text" /></x-ui.field>
            <x-ui.field name="quiz.questions.{{ $index }}.type" label="Kind of question" class="max-w-xs">
                <x-ui.select name="quiz.questions.{{ $index }}.type" wire:model.live="quiz.questions.{{ $index }}.type">
                    @foreach (QuestionType::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>

            <div class="flex flex-col gap-2" role="group" aria-label="Answers of question {{ $index + 1 }}">
                <p class="text-xs text-empower-subtle">Mark what is right.</p>
                @foreach ($type === QuestionType::TrueFalse ? ['True', 'False'] : $question['options'] as $number => $text)
                    <div class="flex items-center gap-3" wire:key="option-{{ $index }}-{{ $number }}">
                        @if ($type === QuestionType::Multiple)
                            <input type="checkbox" value="{{ $number }}" wire:model="quiz.questions.{{ $index }}.many" class="size-4 shrink-0 accent-navy" aria-label="Answer {{ $number + 1 }} is right">
                        @else
                            <input type="radio" name="right-{{ $index }}" value="{{ $number }}" wire:model="quiz.questions.{{ $index }}.one" class="size-4 shrink-0 accent-navy" aria-label="Answer {{ $number + 1 }} is right">
                        @endif
                        @if ($type === QuestionType::TrueFalse)
                            <span class="text-sm">{{ $text }}</span>
                        @else
                            <div class="min-w-0 grow">
                                <x-ui.input name="quiz.questions.{{ $index }}.options.{{ $number }}" maxlength="500" wire:model="quiz.questions.{{ $index }}.options.{{ $number }}" aria-label="Answer {{ $number + 1 }}" />
                                @error("quiz.questions.{$index}.options.{$number}")<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                            </div>
                            @if (count($question['options']) > 2)<x-ui.button variant="ghost" wire:click="removeOption({{ $index }}, {{ $number }})">Remove<span class="sr-only"> answer {{ $number + 1 }}</span></x-ui.button>@endif
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap gap-1">
                @if ($type !== QuestionType::TrueFalse && count($question['options']) < QuizWriter::MAX_OPTIONS)<x-ui.button variant="ghost" wire:click="addOption({{ $index }})">Add an answer</x-ui.button>@endif
                @unless ($loop->first)<x-ui.button variant="ghost" wire:click="moveQuestion({{ $index }}, -1)">Up<span class="sr-only">: question {{ $index + 1 }}</span></x-ui.button>@endunless
                @unless ($loop->last)<x-ui.button variant="ghost" wire:click="moveQuestion({{ $index }}, 1)">Down<span class="sr-only">: question {{ $index + 1 }}</span></x-ui.button>@endunless
                @if (count($quiz['questions']) > 1)<x-ui.button variant="ghost" wire:click="removeQuestion({{ $index }})">Remove question {{ $index + 1 }}</x-ui.button>@endif
            </div>
        </fieldset>
    @endforeach

    @if (count($quiz['questions'] ?? []) < QuizWriter::MAX_QUESTIONS)
        <div><x-ui.button variant="secondary" wire:click="addQuestion">Add a question</x-ui.button></div>
    @endif
</div>
