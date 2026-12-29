<x-layouts::guest title="Signed out">
    <x-ui.card>
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">You are signed out of Empower LMS</h1>

        @if ($marketplaceLogoutUrl !== null)
            <p class="text-sm text-empower-subtle">You may still be signed in to Empower Marketplace. On a shared computer, sign out there too.</p>
            <x-ui.button :href="$marketplaceLogoutUrl">Sign out of Empower Marketplace</x-ui.button>
        @endif

        <x-ui.button variant="ghost" :href="route('home')">Back to the start page</x-ui.button>
    </x-ui.card>
</x-layouts::guest>
