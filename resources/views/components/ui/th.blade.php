@props(['sort' => null, 'sorting' => null])

{{-- A column heading. With "sort" the column can be sorted; the page uses App\Support\SortsTable and passes its sorting(). --}}
@php($direction = $sort !== null && $sorting[0] === $sort ? $sorting[1] : null)

<th scope="col" @if ($direction !== null) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif {{ $attributes }}>
    @if ($sort === null)
        {{ $slot }}
    @else
        <button type="button" wire:click="sortBy('{{ $sort }}')" @class(['group/sort relative inline-flex items-end gap-1 text-left align-bottom leading-4 font-semibold hover:text-navy after:absolute after:-inset-2.5', 'text-navy' => $direction !== null])>
            {{ $slot }}
            <svg @class(['mb-0.5 size-3 shrink-0 transition-transform', 'opacity-0 group-hover/sort:opacity-50 group-focus-visible/sort:opacity-50' => $direction === null, 'rotate-180' => $direction === 'desc']) fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6" /></svg>
        </button>
    @endif
</th>
