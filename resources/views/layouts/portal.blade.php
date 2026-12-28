@props(['title' => null])

@php($portal = app(\App\Modules\Companies\Services\PortalNavigation::class)->for(auth()->user()))

<x-layouts::app :$title>
    <x-slot:navigation>
        @foreach ($portal['links'] as $link)
            <x-ui.nav-link :href="route($link['route'])" :active="request()->routeIs($link['route'])">{{ $link['label'] }}</x-ui.nav-link>
        @endforeach

        <form method="POST" action="{{ route('logout') }}" class="mt-2 border-t border-empower-border pt-2">
            @csrf
            <button type="submit" class="flex min-h-10 w-full items-center rounded-lg px-3 text-sm font-medium text-empower-subtle hover:bg-page hover:text-navy">Sign out</button>
        </form>
    </x-slot:navigation>

    <x-slot:header>
        <div class="min-w-0 text-right text-sm">
            <p class="truncate font-semibold text-navy">{{ $portal['company']?->name ?? auth()->user()->name }}</p>
            @if ($portal['canSwitch'])
                <a href="{{ route('companies.choose') }}" class="text-xs font-medium text-accent-dark underline">Switch practice</a>
            @endif
        </div>
    </x-slot:header>

    {{ $slot }}
</x-layouts::app>
