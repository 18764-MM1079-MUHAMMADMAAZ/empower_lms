@props(['href', 'active' => false])

<a href="{{ $href }}" wire:navigate @if ($active) aria-current="page" @endif {{ $attributes->class([
    'flex min-h-10 items-center rounded-lg px-3 text-sm font-medium transition-colors',
    'bg-navy text-white' => $active,
    'text-empower-subtle hover:bg-page hover:text-navy' => ! $active,
]) }}>{{ $slot }}</a>
