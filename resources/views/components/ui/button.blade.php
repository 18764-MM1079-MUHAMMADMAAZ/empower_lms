@props(['variant' => 'primary', 'href' => null, 'type' => 'button', 'isSmall' => false])

{{-- Livewire sets data-loading on the element that sent the request, which shows the spinner. For a form that is the form, not its button. --}}
@php
    $classes = 'group inline-flex items-center justify-center rounded-lg font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60 data-loading:pointer-events-none data-loading:opacity-70 '.($isSmall ? 'min-h-8 gap-1.5 px-2.5 py-1 text-[0.8125rem] ' : 'min-h-10 gap-2 px-3.5 py-1.5 text-sm sm:min-h-9 ').match ($variant) {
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
        <x-ui.spinner @class(['hidden group-data-loading:block', 'in-[form[data-loading]]:block' => $type === 'submit']) />
        {{ $slot }}
    </button>
@endif
