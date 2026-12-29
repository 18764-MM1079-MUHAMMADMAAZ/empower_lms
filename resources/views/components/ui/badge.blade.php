@props(['tone' => 'neutral'])

{{-- A status: a mark in its colour and a word, so that it never depends on the colour. --}}
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 text-sm font-medium whitespace-nowrap text-empower-text']) }}><span aria-hidden="true" @class(['size-2 shrink-0 rounded-[2px]', match ($tone) {
    'success' => 'bg-success',
    'warning' => 'bg-warning-mark',
    'danger' => 'bg-danger',
    'info' => 'bg-accent-dark',
    'neutral' => 'border border-empower-field',
}])></span>{{ $slot }}</span>
