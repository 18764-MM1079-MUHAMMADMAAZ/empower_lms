@props(['name', 'title'])

{{-- A native dialog: the browser keeps focus inside, closes on Escape and returns focus afterwards.
     Open it with $dispatch('open-modal', { name: '...' }), close it with close-modal. --}}
<dialog x-data x-on:open-modal.window="$event.detail.name === @js($name) && ! $el.open && $el.showModal()"
    x-on:close-modal.window="$event.detail.name === @js($name) && $el.close()"
    x-on:click.self="$el.close()" wire:ignore.self aria-labelledby="{{ $name }}-title"
    {{ $attributes->merge(['class' => 'm-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl bg-white p-0 text-empower-text shadow-xl backdrop:bg-navy-dark/50']) }}>
    <div class="flex flex-col gap-4 p-6">
        <h2 id="{{ $name }}-title" class="text-lg font-semibold text-navy">{{ $title }}</h2>
        <div class="text-sm">{{ $slot }}</div>
        @isset($actions)
            <div class="flex flex-wrap justify-end gap-2">{{ $actions }}</div>
        @endisset
    </div>
</dialog>
