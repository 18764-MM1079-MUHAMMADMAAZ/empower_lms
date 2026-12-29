@props(['caption', 'heads', 'rows', 'label' => 'Show the numbers'])

{{-- The numbers behind a chart, for everyone who cannot or does not want to read it from the picture. --}}
<details class="group border-t border-empower-border pt-1 text-sm" wire:ignore.self>
    <summary class="flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-lg font-medium text-accent-dark hover:underline sm:min-h-8 [&::-webkit-details-marker]:hidden">
        <svg class="size-3.5 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>{{ $label }}<span class="sr-only"> of: {{ $caption }}</span>
    </summary>
    <x-ui.table :caption="$caption" class="mt-2 max-h-72 overflow-y-auto" data-tour="">
        <x-slot:head>@foreach ($heads as $head)<x-ui.th @class(['num' => ! $loop->first])>{{ $head }}</x-ui.th>@endforeach</x-slot:head>
        @foreach ($rows as $row)
            <tr>@foreach ($row as $cell)<td @class(['num' => ! $loop->first])>{{ $cell }}</td>@endforeach</tr>
        @endforeach
    </x-ui.table>
</details>
