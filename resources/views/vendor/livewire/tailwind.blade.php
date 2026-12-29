{{-- Paging below a list. Replaces Livewire's own, which turns dark with the computer while our pages do not. --}}
@php
    $scrollTo ??= 'body';
    $scroll = $scrollTo === false ? '' : '($el.closest('.Js::from($scrollTo).') || document.querySelector('.Js::from($scrollTo).')).scrollIntoView()';
    $name = $paginator->getPageName();
    $item = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-2.5 text-sm font-medium tabular-nums';
@endphp

<div>
    @if ($paginator->hasPages())
        <nav aria-label="Pages" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
            <p class="text-sm text-empower-subtle tabular-nums">{{ number_format($paginator->firstItem() ?? 0) }} to {{ number_format($paginator->lastItem() ?? 0) }} of {{ number_format($paginator->total()) }}</p>
            <div class="flex items-center gap-1">
                <button type="button" wire:click="previousPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled($paginator->onFirstPage()) class="{{ $item }} text-accent-dark hover:bg-neutral-soft disabled:cursor-default disabled:text-empower-field disabled:hover:bg-transparent">Previous</button>
                <span class="px-2 text-sm text-empower-subtle sm:hidden">Page {{ $paginator->currentPage() }}</span>
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="hidden px-1 text-empower-subtle sm:inline" aria-hidden="true">…</span>
                    @else
                        @foreach ($element as $page => $url)
                            <span wire:key="paginator-{{ $name }}-page{{ $page }}" class="hidden sm:inline">
                                @if ($page === $paginator->currentPage())
                                    <span aria-current="page" class="{{ $item }} bg-navy text-white">{{ $page }}</span>
                                @else
                                    <button type="button" wire:click="gotoPage({{ $page }}, '{{ $name }}')" x-on:click="{{ $scroll }}" aria-label="Go to page {{ $page }}" class="{{ $item }} text-navy hover:bg-neutral-soft">{{ $page }}</button>
                                @endif
                            </span>
                        @endforeach
                    @endif
                @endforeach
                <button type="button" wire:click="nextPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled(! $paginator->hasMorePages()) class="{{ $item }} text-accent-dark hover:bg-neutral-soft disabled:cursor-default disabled:text-empower-field disabled:hover:bg-transparent">Next</button>
            </div>
        </nav>
    @endif
</div>
