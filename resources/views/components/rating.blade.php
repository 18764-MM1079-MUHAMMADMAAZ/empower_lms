@props(['name', 'label', 'lowest', 'highest'])

{{-- A choice from 1 to 5 for the Livewire property $name. --}}
<fieldset class="flex min-w-0 flex-col gap-1.5" aria-describedby="{{ $name }}-error">
    <legend class="mb-1.5 text-sm font-medium">{{ $label }} <span class="text-danger" aria-hidden="true">*</span></legend>
    <div class="flex max-w-72 gap-2">
        @foreach (range(1, 5) as $number)
            <label class="flex h-10 flex-1 cursor-pointer items-center justify-center rounded-lg border border-empower-field bg-white text-sm font-medium hover:bg-page has-checked:border-navy has-checked:bg-navy has-checked:text-white has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent">
                <input type="radio" name="{{ $name }}" value="{{ $number }}" wire:model="{{ $name }}" required class="sr-only">{{ $number }}@if ($number === 1)<span class="sr-only">, {{ $lowest }}</span>@elseif ($number === 5)<span class="sr-only">, {{ $highest }}</span>@endif
            </label>
        @endforeach
    </div>
    <div aria-hidden="true" class="flex max-w-72 justify-between text-xs text-empower-subtle"><span>{{ $lowest }}</span><span>{{ $highest }}</span></div>
    <x-ui.error :$name />
</fieldset>
