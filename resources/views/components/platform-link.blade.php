@props(['href' => null])

{{-- A name or number in a list that leads to another Platform page. Without href it is plain text: the page belongs to a part that this sub-admin does not have. --}}
@if ($href !== null)<a href="{{ $href }}" wire:navigate {{ $attributes->class(['text-accent-dark hover:underline']) }}>{{ $slot }}</a>@else<span {{ $attributes }}>{{ $slot }}</span>@endif
