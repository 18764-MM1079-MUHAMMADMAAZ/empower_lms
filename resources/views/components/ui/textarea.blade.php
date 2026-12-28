@aware(['hint' => null, 'required' => false])
@props(['name'])

@php
    $invalid = $errors->has($name);
    $describedBy = trim(($hint !== null ? "{$name}-hint " : '').($invalid ? "{$name}-error" : ''));
@endphp

<textarea id="{{ $name }}" name="{{ $name }}" @required($required) @if ($invalid) aria-invalid="true" @endif @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    {{ $attributes->merge(['rows' => 4])->class(['w-full rounded-lg border bg-white px-3 py-2 text-sm text-empower-text placeholder:text-empower-muted disabled:bg-neutral-soft', 'border-danger' => $invalid, 'border-empower-field' => ! $invalid]) }}>{{ $slot }}</textarea>
