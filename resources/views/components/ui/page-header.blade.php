@props(['title', 'description' => null])

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-start justify-between gap-4', 'data-tour' => 'header']) }}>
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-bold text-navy">{{ $title }}</h1>
        @if ($description !== null)
            <p class="text-sm text-empower-subtle">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div data-tour="actions" class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
