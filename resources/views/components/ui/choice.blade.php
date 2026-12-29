@props(['title', 'text' => null])

{{-- A tick or a radio button with an explanation. All attributes go to the input. --}}
<label class="flex cursor-pointer items-start gap-3 text-sm">
    <input {{ $attributes->merge(['type' => 'checkbox', 'class' => 'mt-0.5 size-4 shrink-0 accent-navy']) }}>
    <span class="min-w-0"><span class="font-medium">{{ $title }}</span>@if ($text !== null)<span class="block text-xs text-empower-subtle">{{ $text }}</span>@endif</span>
</label>
