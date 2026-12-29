@props(['isAllowed'])

{{-- Whether a role has a permission: a tick or a line, and a word for screen readers. --}}
<svg {{ $attributes->merge(['class' => 'size-5 shrink-0']) }} viewBox="0 0 20 20" fill="none" aria-hidden="true">
    @if ($isAllowed)
        <circle cx="10" cy="10" r="9" class="fill-success" /><path d="M6 10.5l2.75 2.75L14 7.75" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
    @else
        <path d="M7 10h6" class="stroke-empower-field" stroke-width="1.5" stroke-linecap="round" />
    @endif
</svg><span class="sr-only">{{ $isAllowed ? 'Yes' : 'No' }}</span>
