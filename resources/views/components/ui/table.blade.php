@props(['caption'])

{{-- The caption names the table for screen readers. Wide tables scroll inside their own box. --}}
<div {{ $attributes->merge(['class' => 'overflow-x-auto rounded-2xl border border-empower-border bg-white', 'data-tour' => 'table']) }} tabindex="0" role="region" aria-label="{{ $caption }}">
    <table class="w-full text-left text-sm text-empower-text [&_td]:px-4 [&_td]:py-3 [&_th]:px-4 [&_th]:py-3">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead class="bg-page text-xs font-semibold text-empower-subtle">
            <tr>{{ $head }}</tr>
        </thead>
        <tbody class="divide-y divide-empower-border border-t border-empower-border">
            {{ $slot }}
        </tbody>
    </table>
</div>
