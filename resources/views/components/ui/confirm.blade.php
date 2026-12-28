@props(['name', 'title', 'action', 'confirmLabel', 'variant' => 'danger'])

{{-- Asks before running a Livewire action. This is a courtesy to the user, not a check: the action
     itself must still authorize. When it is done, the action dispatches close-modal with this name. --}}
<x-ui.modal :$name :$title {{ $attributes }}>
    {{ $slot }}

    <x-slot:actions>
        <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: {{ Js::from($name) }} })">Cancel</x-ui.button>
        <x-ui.button :$variant wire:click="{{ $action }}">{{ $confirmLabel }}</x-ui.button>
    </x-slot:actions>
</x-ui.modal>
