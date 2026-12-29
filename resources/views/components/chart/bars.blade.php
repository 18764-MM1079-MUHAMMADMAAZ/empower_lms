@props(['rows', 'done', 'open', 'color' => 'bg-success', 'rest' => 'bg-accent'])

{{-- Ranked bars. The length is the total, and its first part is what is done.
     $rows: list of name, progress (App\Modules\Learning\Data\Progress) and optionally href. --}}
@php($longest = max(1, ...$rows->map(fn (array $row): int => $row['progress']->total)))

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4']) }}>
    <x-chart.legend :entries="[$done => $color, $open => $rest]" />
    <ul class="flex flex-col gap-3.5 text-sm">
        @foreach ($rows as $row)
            <li class="flex flex-col gap-1.5">
                <div class="flex items-baseline justify-between gap-4">
                    @isset($row['href'])<a href="{{ $row['href'] }}" wire:navigate class="min-w-0 font-medium break-words text-accent-dark hover:underline">{{ $row['name'] }}</a>@else<span class="min-w-0 font-medium break-words">{{ $row['name'] }}</span>@endisset
                    <span class="shrink-0 text-xs text-empower-subtle tabular-nums"><strong class="text-sm font-semibold text-navy">{{ number_format($row['progress']->done) }}</strong> of {{ number_format($row['progress']->total) }}</span>
                </div>
                <div aria-hidden="true" class="flex h-2.5 gap-0.5" style="width: {{ max(1, round(100 * $row['progress']->total / $longest, 2)) }}%">
                    @if ($row['progress']->done > 0)<div @class([$color, 'min-w-1', 'rounded-r-[4px]' => $row['progress']->done === $row['progress']->total]) style="flex: {{ $row['progress']->done }} 1 0"></div>@endif
                    @if ($row['progress']->total > $row['progress']->done)<div class="{{ $rest }} min-w-1 rounded-r-[4px]" style="flex: {{ $row['progress']->total - $row['progress']->done }} 1 0"></div>@endif
                </div>
            </li>
        @endforeach
    </ul>
</div>
