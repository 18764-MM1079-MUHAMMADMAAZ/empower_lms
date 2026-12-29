@props(['outline', 'current' => null])

{{-- The lessons of a course with what is done. The caller has checked that the course is open. --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-4']) }}>
    @foreach ($outline->sections->filter(fn ($section) => $section->lessons->isNotEmpty()) as $section)
        <div class="flex flex-col gap-1">
            <h3 class="px-3 text-sm font-semibold text-navy">{{ $section->title }}</h3>
            <ol class="flex flex-col">
                @foreach ($section->lessons as $lesson)
                    <li>
                        @php($isLocked = $outline->isLocked($lesson))
                        <a @if ($isLocked) role="link" aria-disabled="true" @else href="{{ route('training.lesson', [$outline->enrollment, $lesson]) }}" wire:navigate @endif @if ($lesson->id === $current?->id) aria-current="page" @endif
                            @class(['flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 text-sm', $isLocked ? 'cursor-not-allowed text-empower-subtle' : 'hover:bg-page', 'bg-page font-semibold text-navy' => $lesson->id === $current?->id])>
                            <span aria-hidden="true" @class(['flex size-5 shrink-0 items-center justify-center rounded-full border text-xs', $outline->isDone($lesson) ? 'border-success bg-success text-white' : 'border-empower-field'])>{{ $outline->isDone($lesson) ? '✓' : '' }}</span>
                            <span class="min-w-0">{{ $lesson->title }}@if ($outline->isDone($lesson))<span class="sr-only"> (done)</span>@endif
                                <span class="block text-xs font-normal text-empower-subtle">{{ $lesson->type->shortLabel() }}{{ $lesson->is_required ? '' : ', optional' }}{{ $isLocked ? ', opens after the lessons before it' : '' }}</span></span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>
    @endforeach
</div>
