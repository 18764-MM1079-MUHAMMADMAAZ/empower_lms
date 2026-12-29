@props(['name', 'title', 'submit' => null, 'isWide' => false, 'isOpen' => false])

{{-- A native dialog: the browser keeps focus inside, closes on Escape and returns focus afterwards.
     Open it with $dispatch('open-modal', { name: '...' }), close it with close-modal.
     With "submit" it is a form that calls this Livewire action. --}}
@php($tag = $submit === null ? 'div' : 'form')

<dialog x-data @if ($isOpen) x-init="$nextTick(() => $el.showModal())" @endif x-on:open-modal.window="$event.detail.name === @js($name) && ! $el.open && $el.showModal()"
    x-on:close-modal.window="$event.detail.name === @js($name) && $el.close()"
    x-on:click.self="$el.close()" wire:ignore.self aria-labelledby="{{ $name }}-title"
    {{ $attributes->class(['m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] rounded-xl bg-white p-0 text-empower-text shadow-xl backdrop:bg-navy-dark/50', $isWide ? 'max-w-3xl' : 'max-w-lg']) }}>
    <{{ $tag }} @if ($submit !== null) wire:submit="{{ $submit }}" @endif class="flex max-h-[calc(100dvh-2rem)] flex-col">
        <h2 id="{{ $name }}-title" class="border-b border-empower-border bg-page px-5 py-3.5 text-base font-semibold text-navy">{{ $title }}</h2>
        <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-5 py-4 text-sm">{{ $slot }}</div>
        @isset($actions)
            <div class="flex flex-wrap justify-end gap-2 border-t border-empower-border bg-page px-5 py-3">{{ $actions }}</div>
        @endisset
    </{{ $tag }}>
</dialog>
