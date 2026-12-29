@props(['title'])

{{-- Stands where the table would be, with the same line on top. --}}
<div {{ $attributes->merge(['class' => 'flex flex-col items-start gap-1 border-t-2 border-b border-t-navy border-b-empower-border px-3 py-8']) }}>
    <p class="font-semibold text-navy">{{ $title }}</p>
    <div class="max-w-prose text-sm text-empower-subtle">{{ $slot }}</div>
    @isset($actions)
        <div class="flex flex-wrap gap-2 pt-3">{{ $actions }}</div>
    @endisset
</div>
