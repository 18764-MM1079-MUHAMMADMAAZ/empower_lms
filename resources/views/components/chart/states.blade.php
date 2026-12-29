@props(['states'])

{{-- The United States as tiles of equal size, so that a small state is seen as well as a large one.
     $states: code => number of practices and people. The table beside it has the same, also for unknown states. --}}
@php
    $grid = [
        'AK.-.-.-.-.-.-.-.-.-.ME', '-.-.-.-.-.-.-.-.-.VT.NH', 'WA.ID.MT.ND.MN.IL.WI.MI.NY.RI.MA', 'OR.NV.WY.SD.IA.IN.OH.PA.NJ.CT', 'CA.UT.CO.NE.MO.KY.WV.VA.MD.DE', '-.AZ.NM.KS.AR.TN.NC.SC.DC', '-.-.-.OK.LA.MS.AL.GA', 'HI.-.-.TX.-.-.-.-.FL',
    ];
    $names = config('states');
    $most = max(1, ...array_map(fn (string $code): int => $states[$code]['practices'] ?? 0, array_keys($names)));
    $shades = ['bg-neutral-soft text-empower-subtle', 'bg-accent/20 text-navy', 'bg-accent/50 text-navy', 'bg-accent-dark text-white', 'bg-navy text-white'];
    $words = fn (array $state): string => number_format($state['practices']).' '.Str::plural('practice', $state['practices']).', '.number_format($state['people']).' '.($state['people'] === 1 ? 'person' : 'people');
    $rows = array_map(fn (string $code, array $state): array => [$names[$code] ?? 'State not known', number_format($state['practices']), number_format($state['people'])], array_keys($states), $states);
@endphp

<figure {{ $attributes->merge(['class' => 'flex flex-col gap-4']) }} x-data="{ text: '' }">
    <figcaption class="sr-only">Active practices by state</figcaption>
    <div class="grid items-start gap-x-8 gap-y-6 md:grid-cols-[minmax(0,4fr)_minmax(0,3fr)]">
        <div aria-hidden="true" class="flex max-w-lg flex-col gap-3">
            <div class="grid grid-cols-11 gap-0.5 sm:gap-1" x-on:pointerleave="text = ''">
                @foreach ($grid as $row => $line)
                    @foreach (explode('.', $line) as $column => $code)
                        @continue ($code === '-')
                        @php($state = $states[$code] ?? null)
                        <span class="{{ $shades[$state === null ? 0 : (int) ceil(4 * $state['practices'] / $most)] }} flex aspect-square items-center justify-center rounded-[4px] text-[0.625rem] font-medium hover:outline-2 hover:outline-navy sm:text-xs"
                            style="grid-row: {{ $row + 1 }}; grid-column: {{ $column + 1 }}" x-on:pointerenter="text = {{ Js::from($names[$code].': '.($state === null ? 'no practice' : $words($state))) }}">{{ $code }}</span>
                    @endforeach
                @endforeach
            </div>
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 text-xs text-empower-subtle">
                <span class="min-h-4 font-medium" x-text="text"></span>
                <span class="flex items-center gap-1">Fewer practices @foreach (array_slice($shades, 1) as $shade)<span class="{{ $shade }} size-3 rounded-[2px]"></span>@endforeach More</span>
            </div>
        </div>

        <div class="flex min-w-0 flex-col gap-2">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">The states with the most practices</caption>
                <thead class="text-xs text-empower-subtle"><tr><th scope="col" class="pb-2 font-semibold">State</th><th scope="col" class="num pb-2 pl-4 font-semibold">Practices</th><th scope="col" class="num pb-2 pl-4 font-semibold">People</th></tr></thead>
                <tbody class="divide-y divide-empower-border border-t border-empower-border">
                    @foreach (array_slice($rows, 0, 7) as [$name, $practices, $people])
                        <tr><td class="py-2">{{ $name }}</td><td class="num py-2 pl-4 font-semibold text-navy">{{ $practices }}</td><td class="num py-2 pl-4">{{ $people }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @if (count($rows) > 7)
        <x-chart.numbers caption="Active practices by state" label="Show all {{ count($rows) }} states" :heads="['State', 'Practices', 'People']" :$rows />
    @endif
</figure>
