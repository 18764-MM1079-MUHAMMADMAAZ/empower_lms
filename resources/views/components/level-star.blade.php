@props(['number', 'look' => 'now'])

{{-- The star of a level. "look" is now (gold), reached or ahead. Say the level in text beside it: screen readers skip the star. --}}
<svg viewBox="0 0 48 48" aria-hidden="true" {{ $attributes->class(['shrink-0', match ($look) { 'now' => 'text-gold', 'reached' => 'text-accent-dark', default => 'text-neutral-soft' }]) }}>
    <path d="M24 4l6.200 12.600 13.800 2-10 9.800 2.400 13.800L24 35.700l-12.400 6.500L14 28.400 4 18.600l13.800-2z" fill="currentColor" stroke="currentColor" stroke-width="4" stroke-linejoin="round" />
    <text x="24" y="25.500" text-anchor="middle" dominant-baseline="central" font-size="{{ $number > 9 ? 15 : 18 }}" font-weight="700" @class([match ($look) { 'now' => 'fill-navy-dark', 'reached' => 'fill-white', default => 'fill-empower-subtle' }])>{{ $number }}</text>
</svg>
