@props(['caption', 'steps', 'series', 'hasLegend' => true])

{{-- Lines over time on one axis. $steps: list of short and long names. $series: name => values, text class and background
     class. Without a legend the page itself names the colours. Point at it, or focus it and use the arrow keys, to read one step; the table has every number. --}}
@php
    use App\Support\ChartLine;

    $top = ChartLine::top(max(array_map(fn (array $line): int => max([0, ...$line['values']]), $series)));
    $lines = array_map(fn (array $line): array => [...$line, 'points' => ChartLine::points($line['values'], $top)], $series);
    $count = count($steps);
    $every = max(1, (int) ceil($count / 7));
    $readout = array_map(fn (int $index): array => ['name' => $steps[$index]['long'], 'values' => array_map(fn (array $line): string => number_format($line['values'][$index]), array_values($series)), 'y' => array_map(fn (array $line): float => $line['points'][$index]['y'], array_values($lines))], array_keys($steps));
@endphp

<figure {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-4']) }}
    x-data="{
        at: null,
        steps: {{ Js::from($readout) }},
        get left() { return this.at === null ? 0 : 100 * this.at / Math.max(1, this.steps.length - 1) },
        point(event) { const box = this.$refs.plot.getBoundingClientRect(); this.go(Math.round((event.clientX - box.left) / box.width * (this.steps.length - 1))) },
        go(step) { this.at = Math.min(this.steps.length - 1, Math.max(0, step)) },
    }">
    <figcaption class="sr-only">{{ $caption }}</figcaption>
    @if ($hasLegend)<x-chart.legend :entries="array_map(fn (array $line): string => $line['background'], $series)" />@endif

    <div class="flex gap-3">
        <div aria-hidden="true" class="flex h-56 flex-col justify-between text-right text-xs leading-none text-empower-subtle tabular-nums xl:h-64">
            @foreach ([4, 3, 2, 1, 0] as $quarter)<span class="-my-1.5">{{ Number::abbreviate($top / 4 * $quarter, maxPrecision: 1) }}</span>@endforeach
        </div>

        <div class="min-w-0 grow pr-3 pl-1">
            <div x-ref="plot" tabindex="0" role="group" aria-label="{{ $caption }}. Use the left and right arrow keys to read it."
                x-on:pointermove="point($event)" x-on:pointerdown="point($event)" x-on:pointerleave="at = null" x-on:focus="at ??= steps.length - 1" x-on:blur="at = null"
                x-on:keydown.left.prevent="go((at ?? steps.length) - 1)" x-on:keydown.right.prevent="go((at ?? -1) + 1)" x-on:keydown.escape="at = null"
                class="relative h-56 touch-pan-y outline-offset-4 xl:h-64">
                @foreach ([0, 25, 50, 75, 100] as $y)<span aria-hidden="true" @class(['absolute inset-x-0 h-px', $y === 100 ? 'bg-empower-field' : 'bg-empower-border']) style="top: {{ $y }}%"></span>@endforeach

                <svg aria-hidden="true" viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute inset-0 size-full overflow-visible">
                    @foreach ($lines as $line)
                        <g class="{{ $line['text'] }}">
                            <path d="{{ ChartLine::path($line['points']) }} L100 100 L0 100 Z" fill="currentColor" opacity="0.1" />
                            <path d="{{ ChartLine::path($line['points']) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                        </g>
                    @endforeach
                </svg>

                @foreach ($lines as $line)
                    <span aria-hidden="true" x-show="at === null" class="{{ $line['background'] }} absolute size-2.5 -translate-1/2 rounded-full ring-2 ring-white" style="left: 100%; top: {{ end($line['points'])['y'] }}%"></span>
                @endforeach

                <div x-cloak x-show="at !== null" aria-hidden="true" class="pointer-events-none absolute inset-y-0 w-px bg-navy" x-bind:style="{ left: left + '%' }">
                    @foreach (array_values($lines) as $line)
                        <span class="{{ $line['background'] }} absolute left-1/2 size-2.5 -translate-1/2 rounded-full ring-2 ring-white" x-bind:style="{ top: (steps[at]?.y[{{ $loop->index }}] ?? 0) + '%' }"></span>
                    @endforeach
                </div>

                <div x-cloak x-show="at !== null" aria-live="polite" class="pointer-events-none absolute top-0 z-10 flex min-w-36 flex-col gap-1 rounded-lg border border-empower-border bg-white px-3 py-2 text-xs whitespace-nowrap shadow-lg"
                    x-bind:style="left > 50 ? { right: 'calc(' + (100 - left) + '% + 12px)' } : { left: 'calc(' + left + '% + 12px)' }">
                    <span class="text-empower-subtle" x-text="steps[at]?.name"></span>
                    @foreach ($series as $name => $line)
                        <span class="flex items-center gap-2"><span aria-hidden="true" class="{{ $line['background'] }} h-0.5 w-3"></span><strong class="text-sm font-semibold text-navy tabular-nums" x-text="steps[at]?.values[{{ $loop->index }}]"></strong><span class="text-empower-subtle">{{ $name }}</span></span>
                    @endforeach
                </div>
            </div>

            <div aria-hidden="true" class="relative mt-2 h-4 text-xs text-empower-subtle">
                @foreach ($steps as $step)
                    @if (($count - 1 - $loop->index) % $every === 0)
                        <span @class(['absolute -translate-x-1/2 whitespace-nowrap', 'max-sm:hidden' => intdiv($count - 1 - $loop->index, $every) % 2 === 1]) style="left: {{ round(100 * $loop->index / max(1, $count - 1), 2) }}%">{{ $step['short'] }}</span>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    <x-chart.numbers :$caption :heads="['Time', ...array_keys($series)]" :rows="array_map(fn (array $step): array => [$step['name'], ...$step['values']], $readout)" />
</figure>
