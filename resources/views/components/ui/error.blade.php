@props(['name', 'id' => null])

{{-- What is wrong with a field, or with a list of choices. Always there, so that the browser can write in it too (resources/js/form-checks.js). --}}
<p id="{{ $id ?? $name }}-error" data-error aria-live="polite" {{ $attributes->class(['text-xs font-medium text-danger empty:hidden']) }}>@error($name){{ $message }}@enderror</p>
