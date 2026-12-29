@props(['sections', 'lessonId', 'type', 'chosenType', 'quiz'])

@php
    use App\Modules\Courses\Enums\LessonType;
@endphp

{{-- The form of course-content for one lesson, in the place where the lesson stands or will stand. --}}
<form wire:submit="saveLesson" wire:key="form-{{ $lessonId ?? 'new' }}-{{ $type }}" class="flex flex-col gap-5">
    @if ($lessonId === null)
        <fieldset class="flex flex-col gap-1.5">
            <legend class="mb-1.5 text-sm font-medium">What kind of lesson is it?</legend>
            <div class="grid gap-2 sm:grid-cols-2 2xl:grid-cols-3">
                @foreach (LessonType::offered() as $option)
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-empower-field bg-white px-3 py-2 text-sm font-medium hover:bg-page has-checked:border-navy has-checked:bg-info-soft has-checked:ring-1 has-checked:ring-navy has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-dark">
                        <input type="radio" name="type" value="{{ $option->value }}" wire:model.live="type" class="sr-only">
                        <x-lesson-icon :type="$option" class="text-navy" />{{ $option->label() }}
                    </label>
                @endforeach
            </div>
            <x-ui.error name="type" />
        </fieldset>
    @endif

    <div class="grid items-start gap-4 md:grid-cols-2">
        <x-ui.field name="lessonTitle" label="Title" required><x-ui.input name="lessonTitle" wire:model="lessonTitle" maxlength="255" /></x-ui.field>
        <x-ui.field name="section" label="Section" required>
            <x-ui.select name="section" wire:model="section">
                @foreach ($sections as $target)<option value="{{ $target->id }}">{{ $target->title }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
    </div>

    @if ($chosenType === LessonType::Text)
        <div class="flex flex-col gap-1.5">
            <span class="text-sm font-medium">Text <span class="text-danger" aria-hidden="true">*</span></span>
            <x-rich-text model="body" label="Text of the lesson" />
            <x-ui.error name="body" />
        </div>
    @elseif ($chosenType === LessonType::Session)
        <div class="flex flex-col gap-1.5">
            <span class="text-sm font-medium">What people should know</span>
            <x-rich-text model="body" label="What people should know" />
            <x-ui.error name="body" />
            <p class="text-xs text-empower-subtle">For example what it is about and what to bring. You set the dates under “Sessions”, after this course is saved. The lesson is finished once a trainer has noted that the person came.</p>
        </div>
    @elseif ($chosenType === LessonType::VideoLink)
        <x-ui.field name="videoUrl" label="Address of the video" hint="From YouTube or Vimeo. Anyone with the address can also watch it there." required><x-ui.input name="videoUrl" type="url" wire:model="videoUrl" /></x-ui.field>
    @elseif ($chosenType === LessonType::Quiz)
        <x-quiz-form :$quiz />
    @else
        <div x-data="{ progress: null }" x-on:livewire-upload-start="progress = 0" x-on:livewire-upload-progress="progress = $event.detail.progress" x-on:livewire-upload-finish="progress = null" x-on:livewire-upload-error="progress = null" class="flex flex-col gap-2">
            <x-ui.field name="file" :label="$lessonId === null ? 'File' : 'New file (leave empty to keep the present one)'" :hint="$chosenType->label().', up to '.$chosenType->maxMegabytes().' MB'" :required="$lessonId === null"><x-ui.input name="file" type="file" wire:model="file" :accept="$chosenType->accept()" :data-max-mb="$chosenType->maxMegabytes()" /></x-ui.field>
            <progress x-cloak x-show="progress !== null" max="100" x-bind:value="progress" class="w-full" aria-label="Upload"></progress>
            @if ($chosenType === LessonType::Scorm)<p class="text-xs text-empower-subtle">A ready-made course as you get it from its maker: SCORM 1.2 or 2004, with one part. It reports itself when someone has finished.{{ $lessonId === null ? '' : ' With a new file, people who have begun start again.' }}</p>@endif
        </div>
    @endif

    <x-ui.choice wire:model="required" title="Needed to finish the course" text="Without the tick the lesson is optional." />

    {{-- Stays in view, since a quiz can be long. --}}
    <div class="sticky bottom-0 z-10 -mx-3 -mb-3 flex flex-wrap gap-2 border-t border-empower-border bg-page px-3 py-2.5 sm:-mx-4 sm:-mb-4 sm:px-4">
        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="file, saveLesson">Save lesson</x-ui.button>
        <x-ui.button variant="ghost" wire:click="closeLesson">Cancel</x-ui.button>
    </div>
</form>
