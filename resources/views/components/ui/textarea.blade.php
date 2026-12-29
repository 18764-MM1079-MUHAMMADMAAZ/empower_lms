@aware(['hint' => null, 'required' => false, 'controlId' => null])
@props(['name'])

@php
    $id = $controlId ?? $name;
    $invalid = $errors->has($name);
    $describedBy = trim(($hint !== null ? "{$id}-hint " : '').($invalid ? "{$id}-error" : ''));
@endphp

<textarea id="{{ $id }}" name="{{ $name }}" @required($required) @if ($invalid) aria-invalid="true" @endif @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    {{ $attributes->merge(['rows' => 4])->class(['w-full rounded-lg border bg-white px-2.5 py-1.5 text-sm text-empower-text placeholder:text-empower-subtle border-empower-field aria-invalid:border-danger aria-invalid:ring-1 aria-invalid:ring-danger disabled:cursor-not-allowed disabled:bg-neutral-soft disabled:text-empower-subtle']) }}>{{ $slot }}</textarea>
