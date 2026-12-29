@props(['label', 'value', 'icon', 'href' => null, 'note' => null])

{{-- A number with its meaning, on overviews of the whole platform. The whole tile is the link. --}}
<div {{ $attributes->merge(['class' => 'group relative flex min-w-0 flex-col gap-3 bg-white p-4 focus-within:bg-page hover:bg-page sm:p-5']) }}>
    <div class="flex items-center gap-2.5">
        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-info-soft text-navy"><x-nav-icon :route="$icon" /></span>
        @if ($href !== null)
            <a href="{{ $href }}" wire:navigate class="min-w-0 text-sm leading-tight font-medium text-empower-text group-hover:underline after:absolute after:inset-0">{{ $label }}</a>
        @else
            <span class="min-w-0 text-sm leading-tight font-medium">{{ $label }}</span>
        @endif
    </div>
    <div>
        <p class="text-[1.75rem] leading-none font-semibold tracking-tight text-navy">{{ is_int($value) ? number_format($value) : $value }}</p>
        @if ($note !== null)<p class="mt-2 text-xs text-empower-subtle">{{ $note }}</p>@endif
    </div>
</div>
