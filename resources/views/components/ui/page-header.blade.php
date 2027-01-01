@props(['title', 'description' => null])

@php($hasPicture = isset($picture) && $picture->hasActualContent())

{{-- With a picture slot, the picture stands before the title; on a phone above it. --}}
<div {{ $attributes->class(['flex flex-wrap justify-between gap-x-6 gap-y-3', $hasPicture ? 'items-center sm:flex-nowrap' : 'items-end'])->merge(['data-tour' => 'header']) }}>
    @if ($hasPicture)<div class="w-full shrink-0 sm:w-48 lg:w-56">{{ $picture }}</div>@endif
    <div @class(['flex max-w-3xl min-w-0 flex-col gap-1', 'sm:mr-auto' => $hasPicture])>
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight break-words text-navy">{{ $title }}</h1>
        @if ($description !== null)
            <p class="text-sm text-empower-subtle">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div data-tour="actions" @class(['flex flex-wrap items-center gap-2', 'sm:shrink-0' => $hasPicture])>{{ $actions }}</div>
    @endisset
</div>
