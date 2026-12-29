@props(['href', 'active' => false])

<a href="{{ $href }}" wire:navigate @if ($active) aria-current="page" @endif {{ $attributes->class([
    'flex min-h-10 items-center gap-2.5 rounded-lg px-2.5 lg:min-h-8 text-sm font-medium transition-colors',
    'bg-navy text-white' => $active,
    'text-empower-subtle hover:bg-neutral-soft hover:text-navy' => ! $active,
]) }}>{{ $slot }}</a>
