<x-layouts::guest>
    <x-ui.card>
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">Compliance training for your practice</h1>

        @if (\App\Modules\Identity\Services\MarketplaceSignIn::isConfigured())
            <p class="text-sm text-empower-subtle">Take your courses, and see who in your practice is trained. You sign in with your Empower Marketplace account.</p>
            <x-ui.button :href="route('login')">Sign in with Empower Marketplace</x-ui.button>
        @else
            <p class="text-sm text-empower-subtle">To start, sign in to Empower Marketplace and choose <strong class="text-empower-text">Go to LMS</strong>.</p>
        @endif

        @if (app()->isLocal())
            <x-ui.button variant="secondary" :href="route('dev.sign-in')">Demo sign-in (this computer only)</x-ui.button>
        @endif
    </x-ui.card>
</x-layouts::guest>
