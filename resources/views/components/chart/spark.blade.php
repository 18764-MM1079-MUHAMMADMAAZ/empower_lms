@props(['values'])

{{-- The shape of a trend beside its number, without an axis. The number and its text say it in words. --}}
@php($points = \App\Support\ChartLine::points($values, max(1, ...$values)))

<div aria-hidden="true" {{ $attributes->merge(['class' => 'relative h-9 w-24']) }}>
    <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute inset-0 size-full overflow-visible text-empower-field"><path d="{{ \App\Support\ChartLine::path($points) }}" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" /></svg>
    <span class="absolute size-2 -translate-1/2 rounded-full bg-accent-dark ring-2 ring-white" style="left: 100%; top: {{ end($points)['y'] }}%"></span>
</div>
