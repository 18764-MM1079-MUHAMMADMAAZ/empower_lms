@props(['caption'])

{{-- The caption names the table for screen readers. The navy line on top marks every register. Wide tables scroll inside their own box. --}}
<div {{ $attributes->merge(['class' => 'relative overflow-x-auto border-t-2 border-b border-t-navy border-b-empower-border bg-white', 'data-tour' => 'table']) }} tabindex="0" role="region" aria-label="{{ $caption }}">
    <table class="w-full text-left text-sm text-empower-text [&_td]:px-3 [&_td]:py-2.5 [&_th]:px-3 [&_th]:py-2.5">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead class="bg-page text-xs font-semibold text-empower-subtle [&_th]:align-bottom [&_th]:leading-4">
            <tr>{{ $head }}</tr>
        </thead>
        <tbody class="divide-y divide-empower-border border-t border-empower-border [&_tr]:hover:bg-page">
            {{ $slot }}
        </tbody>
    </table>
</div>
