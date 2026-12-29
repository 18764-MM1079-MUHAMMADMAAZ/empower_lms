@props(['title' => null])

@php($portal = app(\App\Modules\Companies\Services\PortalNavigation::class)->for(auth()->user()))

<x-layouts::app :$title>
    <x-slot:navigation>
        @foreach ($portal['portals'] as $key => $links)
            <div data-tour="menu-{{ $key }}" class="flex flex-col gap-1">
                <p id="menu-{{ $key }}" class="px-3 pb-1 text-xs font-semibold text-empower-subtle">{{ \App\Modules\Companies\Enums\Portal::from($key)->label() }}</p>
                <div role="group" aria-labelledby="menu-{{ $key }}" class="flex flex-col gap-1">
                    @foreach ($links as $link)
                        <x-ui.nav-link :href="route($link['route'])" :active="request()->routeIs($link['route'])" data-tour="link-{{ $link['route'] }}">{{ $link['label'] }}</x-ui.nav-link>
                    @endforeach
                </div>
            </div>
        @endforeach
    </x-slot:navigation>

    <x-slot:header>
        <livewire:portal-tour :route="(string) request()->route()?->getName()" />
        <livewire:notification-bell />
        <x-account-menu :company="$portal['company']" :can-switch="$portal['canSwitch']" />
    </x-slot:header>

    {{ $slot }}
</x-layouts::app>
