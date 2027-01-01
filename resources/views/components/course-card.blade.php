@props(['enrollment', 'progress', 'reason' => null, 'isAllowed' => true])

{{-- One course of a learner. "reason" says why it cannot be opened now. The button covers the whole card, so a click anywhere opens the course. --}}
@php
    $isOpen = $enrollment->status->isOpen();
    $title = $enrollment->course->title;
@endphp

<li {{ $attributes->class(['relative flex min-w-0 flex-col overflow-hidden rounded-xl border border-empower-border bg-white', 'transition-colors hover:border-accent-dark' => $reason === null]) }}>
    <x-course-picture :course="$enrollment->course" class="w-full rounded-none" />

    <div class="flex grow flex-col gap-3 p-4">
        <div class="flex flex-col gap-1.5">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                <x-ui.badge :tone="$enrollment->status->tone()">{{ $enrollment->status->label() }}</x-ui.badge>
                @if ($enrollment->isOverdue())<x-ui.badge tone="danger">Late</x-ui.badge>@elseif ($enrollment->isExpired())<x-ui.badge tone="danger">No longer valid</x-ui.badge>@endif
            </div>
            <h3 class="font-medium break-words text-navy">{{ $title }}</h3>
            <p class="flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-empower-subtle">
                <span>{{ $enrollment->completed_at === null ? 'Since '.$enrollment->enrolled_at->local()->format('M j, Y') : 'Finished on '.$enrollment->completed_at->local()->format('M j, Y') }}</span>
                @if ($isOpen && $enrollment->due_on !== null)<span class="font-medium text-empower-text">Due {{ $enrollment->due_on->format('M j, Y') }}</span>@elseif ($enrollment->expires_on !== null)<span>Valid until {{ $enrollment->expires_on->format('M j, Y') }}</span>@endif
            </p>
            @if ($reason !== null && $isAllowed)<p class="text-sm">{{ $reason }}</p>@endif
        </div>

        <div class="mt-auto flex flex-col gap-3">
            @if ($isOpen)<x-ui.progress :$progress :label="'Progress of '.$title" />@endif
            @if ($reason === null)<x-ui.button :variant="$isOpen ? 'primary' : 'secondary'" :href="route('training', $enrollment)" wire:navigate class="w-full after:absolute after:inset-0">Open<span class="sr-only"> {{ $title }}</span></x-ui.button>@endif
        </div>
    </div>
</li>
