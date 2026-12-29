{{-- Made-up people only. Local only: see DemoSignInController. --}}
<x-layouts::guest title="Demo sign-in">
    <x-ui.card>
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">Sign in as a demo person</h1>
        <p class="text-center text-sm text-empower-subtle">For development on this computer only. It does not exist on a live site.</p>

        @if ($people->isEmpty())
            <x-ui.alert title="No demo people yet">Run <code>php artisan db:seed</code> to add them.</x-ui.alert>
        @else
            <ul class="divide-y divide-empower-border">
                @foreach ($people as $person)
                    <li class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0 text-sm">
                            <p class="font-semibold text-empower-text">{{ $person['name'] }}</p>
                            @if ($person['isPlatformAdmin'])
                                <p class="text-empower-subtle">Super admin: manages the whole LMS</p>
                            @endif
                            @foreach ($person['places'] as $place)
                                <p class="text-empower-subtle">{{ $place }}</p>
                            @endforeach
                        </div>
                        <form method="POST" action="{{ route('dev.sign-in') }}">
                            @csrf
                            <input type="hidden" name="user" value="{{ $person['id'] }}">
                            <x-ui.button type="submit" class="whitespace-nowrap">Sign in<span class="sr-only"> as {{ $person['name'] }}</span></x-ui.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</x-layouts::guest>
