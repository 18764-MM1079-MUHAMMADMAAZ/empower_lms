@props(['name', 'label', 'hint' => null, 'required' => false, 'id' => null])

@php($id ??= $name)

{{-- Label, hint and error around one control. The control reads its id and error state from the name. --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-1.5']) }}>
    <label for="{{ $id }}" class="text-sm font-medium text-empower-text">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>

    {{ $slot }}

    @if ($hint !== null)
        <p id="{{ $id }}-hint" class="text-xs text-empower-subtle">{{ $hint }}</p>
    @endif

    @error($name)
        <p id="{{ $id }}-error" class="text-xs font-medium text-danger">{{ $message }}</p>
    @enderror
</div>
