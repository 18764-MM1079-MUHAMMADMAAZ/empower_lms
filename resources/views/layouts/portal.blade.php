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
        <x-account-menu :company="$portal['company']" :can-switch="$portal['canSwitch']" />
    </x-slot:header>

    {{ $slot }}
</x-layouts::app>
