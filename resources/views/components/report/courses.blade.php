@props(['rows', 'cells', 'totals', 'sorting'])

{{-- One line for each course: a bar with its three parts, the numbers, and the way to the people and the months behind them. --}}
@php($parts = ['finished' => ['Finished', 'bg-success'], 'started' => ['In progress', 'bg-accent'], 'waiting' => ['Not started', 'bg-empower-field']])

<div class="flex flex-col gap-4">
    <x-ui.figures>
        <x-ui.stat label="Enrolled" :value="$totals['total']" />
        @foreach ($parts as $name => [$title])<x-ui.stat :label="$title.', '.round(100 * $totals[$name] / max(1, $totals['total'])).'%'" :value="$totals[$name]" />@endforeach
    </x-ui.figures>
    <x-chart.legend :entries="array_column($parts, 1, 0)" />
    <x-ui.table caption="Completion by course">
        <x-slot:head>
            <x-ui.th sort="course" :$sorting class="min-w-48">Course</x-ui.th>
            <th scope="col" class="w-1/3 min-w-48">Completion</th>
            @foreach ($parts as [$title])<th scope="col" class="num">{{ $title }}</th>@endforeach
            <th scope="col" class="num">Enrolled</th>
            <th scope="col"><span class="sr-only">Actions</span></th>
        </x-slot:head>
        @foreach ($cells as $index => $cell)
            <tr wire:key="course-{{ $rows[$index]->row_id }}">
                <td class="font-medium break-words">{{ $cell['course'] }}</td>
                <td>
                    <div class="flex items-center gap-3">
                        <div aria-hidden="true" class="flex h-2.5 grow gap-0.5">
                            @foreach ($parts as $name => [$title, $color])@if ($cell[$name] > 0)<div class="{{ $color }} min-w-1 first:rounded-l-[4px] last:rounded-r-[4px]" style="flex: {{ $cell[$name] }} 1 0" title="{{ $title }}: {{ number_format($cell[$name]) }}"></div>@endif @endforeach
                        </div>
                        <span class="w-9 text-right font-semibold text-navy tabular-nums">{{ $cell['percent'] }}</span>
                    </div>
                </td>
                @foreach ([...array_keys($parts), 'total'] as $name)<td class="num">{{ number_format($cell[$name]) }}</td>@endforeach
                <td>
                    <div class="flex justify-end gap-2">
                        <x-ui.button variant="secondary" is-small class="whitespace-nowrap" wire:click="openCourse({{ $rows[$index]->row_id }})">People<span class="sr-only"> in {{ $cell['course'] }}</span></x-ui.button>
                        <x-ui.button variant="secondary" is-small class="whitespace-nowrap" wire:click="showMonths({{ $rows[$index]->row_id }})">By month<span class="sr-only">, {{ $cell['course'] }}</span></x-ui.button>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
</div>
