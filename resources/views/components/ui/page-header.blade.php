@props(['title', 'description' => null])

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-end justify-between gap-x-6 gap-y-3', 'data-tour' => 'header']) }}>
    <div class="flex max-w-3xl min-w-0 flex-col gap-1">
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight break-words text-navy">{{ $title }}</h1>
        @if ($description !== null)
            <p class="text-sm text-empower-subtle">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div data-tour="actions" class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
