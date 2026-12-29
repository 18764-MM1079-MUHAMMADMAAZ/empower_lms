@props(['title'])

{{-- A heading that opens to more text. The browser does it, without a script. --}}
<details class="group py-1" wire:ignore.self>
    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 rounded-lg text-sm font-semibold text-navy hover:text-accent-dark [&::-webkit-details-marker]:hidden">
        {{ $title }}
        <svg class="size-4 shrink-0 text-empower-subtle transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
    </summary>
    <div class="flex max-w-3xl flex-col gap-3 pb-4 text-sm leading-relaxed [&_code]:rounded [&_code]:bg-page [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:text-xs [&_code]:break-all [&_ol]:flex [&_ol]:list-decimal [&_ol]:flex-col [&_ol]:gap-2 [&_ol]:pl-5 [&_ul]:flex [&_ul]:list-disc [&_ul]:flex-col [&_ul]:gap-2 [&_ul]:pl-5">{{ $slot }}</div>
</details>
