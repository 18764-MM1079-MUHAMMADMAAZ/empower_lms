@props(['columns', 'rows', 'cells', 'states', 'sortable', 'sorting', 'opensPeople'])

{{-- People down, courses across. The name stays in view while the courses scroll sideways. --}}
@php
    use App\Modules\Reports\Enums\TrainingState;
    use Illuminate\Support\Carbon;

    $courses = collect($columns)->filter(fn (array $column): bool => $column[1] === 'state')->mapWithKeys(fn (array $column, string $name): array => [(int) Str::after($name, '_') => $column[0]]);
    $facts = collect($columns)->except(['person', 'email'])->reject(fn (array $column): bool => $column[1] === 'state');
@endphp

<div class="flex flex-col gap-3">
    <ul class="flex flex-wrap gap-x-5 gap-y-1.5 text-xs text-empower-subtle" aria-label="What the marks mean">
        @foreach ([...TrainingState::cases(), null] as $state)<li class="flex items-center gap-1.5"><x-report.state :$state class="size-4" />{{ $state?->label() ?? 'Not enrolled' }}</li>@endforeach
    </ul>
    <x-ui.table caption="Completion overview">
        <x-slot:head>
            <x-ui.th sort="person" :$sorting class="sticky left-0 z-10 min-w-40 bg-page sm:min-w-56">Person</x-ui.th>
            @foreach ($facts as $name => [$title])<x-ui.th :sort="isset($sortable[$name]) ? $name : null" :$sorting class="whitespace-nowrap">{{ $title }}</x-ui.th>@endforeach
            @foreach ($courses as $id => $title)<th scope="col" class="min-w-28 text-center" wire:key="course-{{ $id }}">{{ $title }}</th>@endforeach
        </x-slot:head>
        @foreach ($cells as $index => $cell)
            <tr class="group" wire:key="overview-{{ $rows[$index]->row_id }}">
                <th scope="row" class="sticky left-0 z-10 max-w-40 bg-white font-normal group-hover:bg-page sm:max-w-72">
                    @if ($opensPeople)<a href="{{ route('company.person', $rows[$index]->row_id) }}" wire:navigate class="block font-medium break-words text-accent-dark hover:underline">{{ $cell['person'] }}</a>@else<span class="block font-medium break-words">{{ $cell['person'] }}</span>@endif
                    <span class="block text-xs break-words text-empower-subtle">{{ $cell['email'] }}</span>
                </th>
                @foreach ($facts as $name => $column)<td @class(['whitespace-nowrap' => $name === 'done', 'min-w-32' => $name !== 'done'])>{{ $cell[$name] ?? '–' }}</td>@endforeach
                @foreach ($courses as $id => $title)
                    @php
                        $entry = $states[$index][$id] ?? null;
                        $words = ($entry['state'] ?? null)?->label() ?? 'Not enrolled';
                        $words .= ($entry['finished'] ?? null) === null ? '' : ' '.Carbon::parse($entry['finished'])->local()->format('M j, Y');
                    @endphp
                    <td class="text-center" title="{{ $title }}: {{ $words }}"><x-report.state :state="$entry['state'] ?? null" class="inline-block" /><span class="sr-only">{{ $words }}</span></td>
                @endforeach
            </tr>
        @endforeach
    </x-ui.table>
</div>
