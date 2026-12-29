@props(['lesson', 'showAnswers' => false])

{{-- The caller has checked that this person may see the lesson. The file route checks it again. --}}
@switch ($lesson->type)
    @case (\App\Modules\Courses\Enums\LessonType::Text)
        {{-- Cleaned by LessonText when it was saved. --}}
        <div class="lesson-text">{!! $lesson->body !!}</div>
        @break
    @case (\App\Modules\Courses\Enums\LessonType::Scorm)
        {{-- Only in a preview: for learners the lesson page gives the enrollment. --}}
        <livewire:play-package :lesson-id="$lesson->id" wire:key="package-{{ $lesson->id }}" />
        @break
    @case (\App\Modules\Courses\Enums\LessonType::Session)
        {{-- Learners also get the choose-session component. --}}
        @if ($lesson->body !== null)<div class="lesson-text">{!! $lesson->body !!}</div>@elseif ($showAnswers)<p class="text-sm">Learners choose one of the dates here.</p>@endif
        @break
    @case (\App\Modules\Courses\Enums\LessonType::VideoLink)
        <iframe src="{{ $lesson->videoLink()->playerUrl() }}" title="{{ $lesson->title }}" loading="lazy" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" class="aspect-video w-full rounded-xl border-0 bg-navy-dark"></iframe>
        @break
    @case (\App\Modules\Courses\Enums\LessonType::Video)
        <video controls preload="metadata" controlslist="nodownload" src="{{ route('lesson-file', $lesson->file) }}" class="aspect-video w-full rounded-xl bg-navy-dark" aria-label="{{ $lesson->title }}"></video>
        @break
    @case (\App\Modules\Courses\Enums\LessonType::Pdf)
        <div class="flex flex-col gap-3">
            <iframe src="{{ route('lesson-file', $lesson->file) }}" title="{{ $lesson->title }}" loading="lazy" class="h-[70vh] w-full rounded-xl border border-empower-border bg-white"></iframe>
            <div><x-ui.button variant="secondary" :href="route('lesson-file', $lesson->file)" target="_blank">Open in a new tab</x-ui.button></div>
        </div>
        @break
    @case (\App\Modules\Courses\Enums\LessonType::Document)
        <div class="flex flex-wrap items-center gap-4 text-sm">
            <span>{{ $lesson->file->original_name }} ({{ Number::fileSize($lesson->file->size) }})</span>
            <x-ui.button variant="secondary" :href="route('lesson-file', $lesson->file)">Download</x-ui.button>
        </div>
        @break
    @case (\App\Modules\Courses\Enums\LessonType::Quiz)
        {{-- Only in a preview: learners get the take-quiz component. --}}
        <div class="flex flex-col gap-3 text-sm">
            <p>{{ trans_choice('{1} 1 question|[2,*] :count questions', $lesson->quiz->questions->count()) }}. {{ $lesson->quiz->pass_percent }}% is needed to pass.</p>
            @if ($showAnswers)
                <ol class="flex flex-col gap-3">
                    @foreach ($lesson->quiz->questions as $question)
                        <li><p class="font-medium">{{ $loop->iteration }}. {{ $question->text }}</p>
                            <ul class="mt-1 flex flex-col gap-1">@foreach ($question->options as $option)<li>{{ $option['correct'] ? '✓' : '–' }} {{ $option['text'] }}@if ($option['correct'])<span class="text-success"> (right)</span>@endif</li>@endforeach</ul></li>
                    @endforeach
                </ol>
            @endif
        </div>
        @break
@endswitch
