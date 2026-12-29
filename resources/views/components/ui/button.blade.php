@props(['variant' => 'primary', 'href' => null, 'type' => 'button'])

{{-- Livewire sets data-loading on the element that sent the request, which shows the spinner. --}}
@php
    $classes = 'group inline-flex min-h-10 items-center justify-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60 data-loading:pointer-events-none data-loading:opacity-70 '.match ($variant) {
        'primary' => 'bg-navy text-white hover:bg-navy-dark',
        'secondary' => 'border border-empower-field bg-white text-navy hover:bg-page',
        'danger' => 'bg-danger text-white hover:bg-danger/90',
        'ghost' => '-my-1.5 text-accent-dark hover:bg-neutral-soft',
    };
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        <x-ui.spinner class="hidden group-data-loading:block" />
        {{ $slot }}
    </button>
@endif
