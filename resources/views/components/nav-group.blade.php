@props(['heading', 'links', 'current' => null])

{{-- A part of the menu that can be closed. The browser remembers which ones someone closed; the one with the open page is always open. --}}
@php
    $id = 'menu-'.Str::slug($heading);
    $isCurrent = isset($links[$current]);
@endphp

<div x-data="{ open: $persist(true).as(@js($id)) }" x-init="{{ $isCurrent ? 'open = true' : '' }}" class="flex flex-col border-t border-empower-border pt-1.5 first:border-t-0 first:pt-0">
    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-expanded="true" aria-controls="{{ $id }}"
        class="flex min-h-10 w-full items-center justify-between rounded-lg px-2.5 lg:min-h-8 text-left text-sm font-semibold text-navy hover:bg-neutral-soft">
        {{ $heading }}
        <svg class="size-4 shrink-0 text-empower-subtle transition-transform" x-bind:class="open || '-rotate-90'" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
    </button>
    <div id="{{ $id }}" x-show="open" class="flex flex-col">
        @foreach ($links as $route => $label)
            <x-ui.nav-link :href="route($route)" :active="$route === $current"><x-nav-icon :$route />{{ $label }}</x-ui.nav-link>
        @endforeach
    </div>
</div>
