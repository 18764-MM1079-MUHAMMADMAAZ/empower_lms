@props(['icon', 'label'])

{{-- For the small tools of a row: move, edit, remove. The label says what it does and to what. --}}
<button type="button" title="{{ $label }}" {{ $attributes->merge(['class' => 'inline-flex size-10 items-center justify-center rounded-lg text-empower-subtle hover:bg-neutral-soft hover:text-navy disabled:cursor-not-allowed disabled:opacity-40 data-loading:pointer-events-none data-loading:opacity-60 sm:size-8']) }}>
    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ [
        'up' => 'M12 19V5M6 11l6-6 6 6',
        'down' => 'M12 5v14M6 13l6 6 6-6',
        'edit' => 'M4 20h4L19 9l-4-4L4 16zM13.500 6.500l4 4',
        'remove' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5',
    ][$icon] }}" /></svg>
    <span class="sr-only">{{ $label }}</span>
</button>
