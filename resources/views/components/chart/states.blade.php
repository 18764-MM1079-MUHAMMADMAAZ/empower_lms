@props(['states'])

{{-- The United States as tiles of equal size, so that a small state is seen as well as a large one.
     $states: code => number of practices and people. The table has the same, also for unknown states. --}}
@php
    $grid = [
        'AK.-.-.-.-.-.-.-.-.-.ME', '-.-.-.-.-.-.-.-.-.VT.NH', 'WA.ID.MT.ND.MN.IL.WI.MI.NY.RI.MA', 'OR.NV.WY.SD.IA.IN.OH.PA.NJ.CT', 'CA.UT.CO.NE.MO.KY.WV.VA.MD.DE', '-.AZ.NM.KS.AR.TN.NC.SC.DC', '-.-.-.OK.LA.MS.AL.GA', 'HI.-.-.TX.-.-.-.-.FL',
    ];
    $names = config('states');
    $most = max(1, ...array_map(fn (string $code): int => $states[$code]['practices'] ?? 0, array_keys($names)));
    $shades = ['bg-neutral-soft text-empower-subtle', 'bg-accent/20 text-navy', 'bg-accent/50 text-navy', 'bg-accent-dark text-white', 'bg-navy text-white'];
    $words = fn (array $state): string => number_format($state['practices']).' '.Str::plural('practice', $state['practices']).', '.number_format($state['people']).' '.($state['people'] === 1 ? 'person' : 'people');
    $known = array_intersect_key($states, $names);
@endphp

<figure {{ $attributes->merge(['class' => 'flex flex-col gap-4']) }} x-data="{ text: '' }">
    <figcaption class="sr-only">Active practices by state</figcaption>
    <div aria-hidden="true" class="grid max-w-2xl grid-cols-11 gap-0.5 sm:gap-1" x-on:pointerleave="text = ''">
        @foreach ($grid as $row => $line)
            @foreach (explode('.', $line) as $column => $code)
                @continue ($code === '-')
                @php($state = $states[$code] ?? null)
                <span class="{{ $shades[$state === null ? 0 : (int) ceil(4 * $state['practices'] / $most)] }} flex aspect-square items-center justify-center rounded-[4px] text-[0.625rem] font-medium hover:outline-2 hover:outline-navy sm:text-xs"
                    style="grid-row: {{ $row + 1 }}; grid-column: {{ $column + 1 }}" x-on:pointerenter="text = {{ Js::from($names[$code].': '.($state === null ? 'no practice' : $words($state))) }}">{{ $code }}</span>
            @endforeach
        @endforeach
    </div>
    <div aria-hidden="true" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 text-xs text-empower-subtle">
        <span class="font-medium" x-text="text || 'Point at a state to see its practices.'"></span>
        <span class="flex items-center gap-1">Fewer @foreach (array_slice($shades, 1) as $shade)<span class="{{ $shade }} size-3 rounded-[2px]"></span>@endforeach More</span>
    </div>
    @if (count($known) < count($states))
        <p class="text-xs text-empower-subtle">{{ $words(['practices' => array_sum(array_column(array_diff_key($states, $known), 'practices')), 'people' => array_sum(array_column(array_diff_key($states, $known), 'people'))]) }} without a known state.</p>
    @endif
    <x-chart.numbers caption="Active practices by state" :heads="['State', 'Practices', 'People']" :rows="array_map(fn (string $code, array $state): array => [$names[$code] ?? 'Not known', number_format($state['practices']), number_format($state['people'])], array_keys($states), $states)" />
</figure>
