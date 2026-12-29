@props(['isDone'])

{{-- Whether a step of a checklist is done. The words beside it say the same. --}}
@if ($isDone)
    <svg {{ $attributes->merge(['class' => 'size-5 shrink-0 text-success']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8 12.500l2.700 2.700L16 9.500" /></svg>
@else
    <svg {{ $attributes->merge(['class' => 'size-5 shrink-0 text-empower-field']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9" /></svg>
@endif
