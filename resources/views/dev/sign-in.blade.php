{{-- Made-up people only. Local only: see DemoSignInController. --}}
<x-layouts::guest title="Demo sign-in">
    <x-ui.card>
        <div class="flex flex-col gap-1">
            <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">Sign in as a demo person</h1>
            <p class="text-sm text-empower-subtle">For development on this computer only. It does not exist on a live site.</p>
        </div>

        @if ($groups->isEmpty())
            <x-ui.alert title="No demo people yet">Run <code>php artisan db:seed</code> to add them.</x-ui.alert>
        @else
            @foreach ($groups as $title => $people)
                <section class="flex flex-col gap-1">
                    <h2 class="text-sm font-semibold text-navy">{{ $title }}</h2>
                    <ul class="divide-y divide-empower-border border-t-2 border-t-navy">
                        @foreach ($people as $person)
                            <li class="flex items-center justify-between gap-4 py-3">
                                <div class="min-w-0 text-sm">
                                    <p class="font-medium text-empower-text">{{ $person['name'] }}</p>
                                    @if ($title === 'Super Admin')
                                        <p class="text-empower-subtle">Manages the whole LMS</p>
                                    @endif
                                    @if ($person['pages'] !== [])
                                        <p class="text-empower-subtle">May open: {{ implode(', ', $person['pages']) }}</p>
                                    @endif
                                    @foreach ($person['places'] as $place)
                                        <p class="text-empower-subtle">{{ $place }}</p>
                                    @endforeach
                                </div>
                                <form method="POST" action="{{ route('dev.sign-in') }}">
                                    @csrf
                                    <input type="hidden" name="user" value="{{ $person['id'] }}">
                                    <x-ui.button type="submit" variant="secondary" class="whitespace-nowrap">Sign in<span class="sr-only"> as {{ $person['name'] }}</span></x-ui.button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </x-ui.card>
</x-layouts::guest>
