<x-layouts::guest title="Sign-in failed">
    <x-ui.card class="text-center">
        <h1 class="text-2xl font-bold text-navy">We could not sign you in</h1>
        <p class="text-sm text-empower-muted">{{ $message }}</p>

        @if ($canRetry)
            <x-ui.button :href="route('login')">Try again</x-ui.button>
        @endif
    </x-ui.card>
</x-layouts::guest>
