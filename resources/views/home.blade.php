<x-layouts::guest>
    <x-ui.card class="text-center">
        <h1 class="text-2xl font-bold text-navy">Empower LMS</h1>

        @if (\App\Modules\Identity\Services\MarketplaceSignIn::isConfigured())
            <p class="text-sm text-empower-muted">Compliance training for your practice. Use your Empower Marketplace account to sign in.</p>
            <x-ui.button :href="route('login')">Sign in with Empower Marketplace</x-ui.button>
        @else
            <p class="text-sm text-empower-muted">Compliance training for your practice. To start, sign in to Empower Marketplace and choose <strong class="text-empower-text">Go to LMS</strong>.</p>
        @endif

        @if (app()->isLocal())
            <x-ui.button variant="secondary" :href="route('dev.sign-in')">Demo sign-in (this computer only)</x-ui.button>
        @endif
    </x-ui.card>
</x-layouts::guest>
