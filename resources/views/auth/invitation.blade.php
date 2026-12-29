<x-layouts::guest title="Invitation">
    <x-ui.card>
        @if ($invitation === null)
            <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">This invitation no longer works</h1>
            <p class="text-sm text-empower-subtle">It was used, cancelled, replaced by a newer one or is too old. Look for a newer email, or ask your practice's admin to send it again.</p>
            <x-ui.button variant="secondary" :href="route('login')">Sign in</x-ui.button>
        @else
            <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">Join {{ $invitation->company->name }}</h1>
            <p class="text-sm text-empower-subtle">This invitation is for <strong class="text-empower-text">{{ $invitation->name }}</strong>, training role {{ $invitation->trainingRole->name }}. Sign in with your Empower Marketplace account to accept it.</p>
            <x-ui.button :href="route('login')">Sign in and accept</x-ui.button>
        @endif
    </x-ui.card>
</x-layouts::guest>
