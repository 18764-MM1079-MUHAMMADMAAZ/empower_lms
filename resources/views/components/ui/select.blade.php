@aware(['hint' => null, 'required' => false, 'id' => null])
@props(['name'])

@php
    $id ??= $name;
    $invalid = $errors->has($name);
    $describedBy = trim(($hint !== null ? "{$id}-hint " : '').($invalid ? "{$id}-error" : ''));
@endphp

<select id="{{ $id }}" name="{{ $name }}" @required($required) @if ($invalid) aria-invalid="true" @endif @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    {{ $attributes->class(['h-10 w-full rounded-lg border bg-white px-2.5 py-1.5 text-sm sm:h-9 text-empower-text placeholder:text-empower-subtle disabled:bg-neutral-soft', 'border-danger' => $invalid, 'border-empower-field' => ! $invalid]) }}>
    {{ $slot }}
</select>
