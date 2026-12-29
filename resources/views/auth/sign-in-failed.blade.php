<x-layouts::guest title="Sign-in failed">
    <x-ui.card>
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">We could not sign you in</h1>
        <p class="text-sm text-empower-subtle">{{ $message }}</p>

        @if ($canRetry)
            <x-ui.button :href="route('login')">Try again</x-ui.button>
        @endif
    </x-ui.card>
</x-layouts::guest>
