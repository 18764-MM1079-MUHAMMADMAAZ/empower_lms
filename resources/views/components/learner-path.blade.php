@props(['path', 'steps', 'closed', 'progress'])

{{-- One learning path of the learner: its courses in their order, and only the next one to do stands out. --}}
@php($next = $steps->first(fn ($enrollment): bool => $enrollment->status->isOpen() && ! isset($closed[$enrollment->id])))

<section {{ $attributes->merge(["class" => "flex flex-col gap-3"]) }}>
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
        <div class="min-w-0">
            <p class="text-xs font-medium text-empower-subtle">Learning path</p>
            <h2 class="text-base font-semibold break-words text-navy">{{ $path->title }}</h2>
            @if ($path->description !== null)<p class="max-w-prose text-sm text-empower-subtle">{{ $path->description }}</p>@endif
        </div>
        <div class="flex items-center gap-3"><x-ui.progress :$progress :label="'Progress of '.$path->title" class="w-40" /><span class="text-xs whitespace-nowrap text-empower-subtle">{{ $progress->done }} of {{ $progress->total }} finished</span></div>
    </div>
    <ol class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border">
        @foreach ($steps as $enrollment)
            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-3">
                @if ($enrollment->status->isOpen())<span @class(['flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold', 'bg-navy text-white' => $enrollment === $next, 'bg-neutral-soft text-empower-subtle' => $enrollment !== $next])>{{ $loop->iteration }}</span>@else<x-ui.check is-done class="size-7" />@endif
                <x-course-picture :course="$enrollment->course" class="w-20 sm:w-24" />
                <div class="min-w-0 grow basis-40">
                    <h3 @class(['font-medium break-words', 'text-navy' => $enrollment === $next || ! $enrollment->status->isOpen(), 'text-empower-subtle' => $enrollment !== $next && $enrollment->status->isOpen()])>{{ $enrollment->course->title }}</h3>
                    <p class="flex flex-wrap items-center gap-x-4 text-sm text-empower-subtle">
                        @if ($enrollment->isOverdue())<x-ui.badge tone="danger">Late</x-ui.badge>@endif
                        @if ($enrollment->completed_at !== null)<span>Finished on {{ $enrollment->completed_at->local()->format('M j, Y') }}</span>@elseif ($enrollment->due_on !== null)<span>Due {{ $enrollment->due_on->format('M j, Y') }}</span>@endif
                        @if (isset($closed[$enrollment->id]))<span>{{ $closed[$enrollment->id] }}</span>@endif
                    </p>
                </div>
                @if (! isset($closed[$enrollment->id]))<x-ui.button :variant="$enrollment === $next ? 'primary' : 'secondary'" :href="route('training', $enrollment)" wire:navigate>Open<span class="sr-only"> {{ $enrollment->course->title }}</span></x-ui.button>@endif
            </li>
        @endforeach
    </ol>
</section>
