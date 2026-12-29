@props(['parts'])

{{-- One whole in its parts. $parts: list of name, value, background class, and optionally the text class inside and a note.
     A share is printed inside where it fits; the list below has every number. --}}
@php($total = array_sum(array_column($parts, 'value')))

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4']) }}>
    <div aria-hidden="true" class="flex h-7 gap-0.5">
        @forelse (array_filter($parts, fn (array $part): bool => $part['value'] > 0) as $part)
            @php($share = 100 * $part['value'] / $total)
            <div class="{{ $part['background'] }} {{ $part['ink'] ?? 'text-white' }} flex min-w-1 items-center rounded-[4px] text-xs font-semibold" style="flex: {{ $part['value'] }} 1 0">@if ($share >= 18)<span class="px-2">{{ round($share) }}%</span>@endif</div>
        @empty
            <div class="grow rounded-[4px] bg-neutral-soft"></div>
        @endforelse
    </div>
    <dl class="flex flex-col divide-y divide-empower-border text-sm">
        @foreach ($parts as $part)
            <div class="flex items-baseline gap-2.5 py-2 first:pt-0 last:pb-0">
                <span aria-hidden="true" class="{{ $part['background'] }} size-2.5 shrink-0 rounded-[2px]"></span>
                <dt class="min-w-0 grow">{{ $part['name'] }}@isset($part['note'])<span class="block text-xs text-empower-subtle">{{ $part['note'] }}</span>@endisset</dt>
                <dd class="font-semibold text-navy">{{ number_format($part['value']) }}</dd>
            </div>
        @endforeach
    </dl>
</div>
