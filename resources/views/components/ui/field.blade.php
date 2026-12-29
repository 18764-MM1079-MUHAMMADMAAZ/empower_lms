@props(['name', 'label', 'hint' => null, 'required' => false, 'controlId' => null])

@php($id = $controlId ?? $name)

{{-- Label, hint and error around one control. The control reads its id and error state from the name. Two forms with
     the same field on one page need a control-id. It is not called "id", because controls would then take over the id of a card around them. --}}
<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-1.5']) }}>
    <label for="{{ $id }}" class="text-sm font-medium text-empower-text">
        <span data-label>{{ $label }}</span>
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>

    {{ $slot }}

    <x-ui.error :$name :$id />

    @if ($hint !== null)
        <p id="{{ $id }}-hint" class="text-xs text-empower-subtle">{{ $hint }}</p>
    @endif
</div>
