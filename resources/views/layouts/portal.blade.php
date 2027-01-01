@props(['title' => null])

@php($portal = app(\App\Modules\Companies\Services\PortalNavigation::class)->for(auth()->user()))

<x-layouts::app :$title>
    <x-slot:navigation>
        @php($current = \App\Modules\Companies\Services\PortalNavigation::linkOf(request()->route()?->getName()))
        @foreach ($portal['groups'] as $heading => $links)
            <x-nav-group :$heading :$links :$current />
        @endforeach
    </x-slot:navigation>

    <x-slot:brand>
        @if ($portal['company']?->logo_path !== null)
            <span class="hidden h-10 shrink-0 items-center border-l border-empower-border pl-3 md:flex">
                <img src="{{ $portal['company']->logoUrl() }}" alt="{{ $portal['company']->name }}" class="max-h-10 max-w-44 object-contain">
            </span>
        @endif
    </x-slot:brand>

    <x-slot:header>
        <livewire:portal-tour :route="(string) request()->route()?->getName()" />
        <livewire:notification-bell />
        @if ($portal['company'] !== null)
            @php($level = app(\App\Modules\Levels\Services\PointTotals::class)->level(app(\App\Modules\Levels\Services\PointTotals::class)->countsOf(auth()->user())))
            <a href="{{ route('levels') }}" wire:navigate aria-label="My level: {{ $level->number }}" title="Level {{ $level->number }}" class="flex size-11 items-center justify-center rounded-lg transition-colors hover:bg-page"><x-level-star :number="$level->number" class="size-7" /></a>
        @endif
        <x-account-menu :company="$portal['company']" :can-switch="$portal['canSwitch']" />
    </x-slot:header>

    {{ $slot }}
</x-layouts::app>
