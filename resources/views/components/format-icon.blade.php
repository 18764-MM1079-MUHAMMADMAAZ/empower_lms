@props(['format'])

@php
    // Drawn on 24 by 24, only lines: a sheet with cells, plain columns, a page of text.
    $path = [
        'xlsx' => 'M4 3h16v18H4zM4 9h16M4 15h16M10 3v18',
        'csv' => 'M4 6h4M11 6h9M4 12h4M11 12h9M4 18h4M11 18h9',
        'pdf' => 'M6 2h9l5 5v15H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM14 2v6h6M9 13h7M9 17h7',
    ][$format->value];
@endphp

<svg {{ $attributes->merge(['class' => 'size-4 shrink-0']) }} fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}" /></svg>
