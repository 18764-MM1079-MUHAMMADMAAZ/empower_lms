@props(['title', 'back' => true])

{{-- Shown when a request cannot be answered. Uses no database and no session: those may be the reason. --}}
<x-layouts::guest :$title>
    <x-ui.card>
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">{{ $title }}</h1>
        <p class="text-sm">{{ $slot }}</p>
        @if ($back)
            <div><x-ui.button :href="route('home')">Go to the start page</x-ui.button></div>
        @endif
    </x-ui.card>
</x-layouts::guest>
