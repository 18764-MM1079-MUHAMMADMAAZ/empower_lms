@props(['title' => null])

{{-- Signed-in pages of all portals. Each portal passes its own links in the "navigation" slot. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if (config('app.debug')) data-debug @endif>
<head>
    @include('layouts.head', ['title' => $title])
</head>
<body class="min-h-screen bg-white font-sans text-empower-text antialiased" x-data="{ menu: false }" x-on:keydown.escape="menu = false">
    <a href="#content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold">Skip to content</a>

    <header class="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-empower-border bg-white px-3 sm:gap-3 sm:px-6">
        @isset($navigation)
            <button type="button" class="inline-flex size-10 items-center justify-center rounded-lg text-navy hover:bg-page lg:hidden"
                x-on:click="menu = ! menu" x-bind:aria-expanded="menu" aria-expanded="false" aria-controls="sidebar" aria-label="Menu" data-tour="menu">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
            </button>
        @endisset

        <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-3">
            <img src="{{ asset('images/logo.webp') }}" alt="Empower" class="h-8 w-auto">
            <span class="hidden text-xs font-semibold text-empower-subtle sm:inline">LMS</span>
        </a>

        {{ $brand ?? '' }}

        @isset($header)
            <div class="ml-auto flex min-w-0 items-center gap-2 sm:gap-2.5">{{ $header }}</div>
        @endisset
    </header>

    <div class="flex">
        @isset($navigation)
            <div x-cloak x-show="menu" x-on:click="menu = false" class="fixed inset-0 top-16 z-10 bg-navy-dark/50 lg:hidden" aria-hidden="true"></div>

            <aside id="sidebar" wire:navigate:scroll x-bind:class="{ hidden: ! menu, flex: menu }"
                class="fixed top-16 bottom-0 z-20 hidden w-60 shrink-0 flex-col overflow-y-auto border-r border-empower-border bg-page p-2 lg:sticky lg:flex lg:h-[calc(100vh-4rem)]">
                <nav aria-label="Main" class="flex flex-col gap-1.5" data-tour="sidebar">{{ $navigation }}</nav>
            </aside>
        @endisset

        <main id="content" class="flex w-full min-w-0 flex-col gap-6 p-4 sm:p-6 lg:p-8">
            {{ $slot }}
        </main>
    </div>

    <x-ask-dialog />
    <x-request-problem />
    @livewireScripts
</body>
</html>
