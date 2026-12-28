<x-layouts::guest title="Welcome">
    <x-ui.card class="text-center">
        <h1 class="text-2xl font-bold text-navy">Welcome, {{ $name }}</h1>
        <p class="text-sm text-empower-muted">
            Empower Marketplace confirmed who you are{{ $practice !== null ? ' and that you work at '.$practice : '' }}.
            Your training account is not set up yet.
        </p>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-ui.button type="submit" variant="secondary">Sign out</x-ui.button>
        </form>
    </x-ui.card>
</x-layouts::guest>
