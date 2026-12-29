@props(['label', 'property', 'options', 'chosen'])

{{-- A few views of the same thing, one at a time. $options: value => name, for the Livewire property. --}}
<div role="group" aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'flex rounded-lg border border-empower-field bg-white p-0.5 text-sm']) }}>
    @foreach ($options as $value => $name)
        <button type="button" wire:key="{{ $property }}-{{ $value }}" wire:click="$set('{{ $property }}', '{{ $value }}')" aria-pressed="{{ $value === $chosen ? 'true' : 'false' }}" @class(['min-h-9 rounded-[4px] px-3 font-medium whitespace-nowrap sm:min-h-7.5', $value === $chosen ? 'bg-navy text-white' : 'text-empower-text hover:bg-page'])>{{ $name }}</button>
    @endforeach
</div>
