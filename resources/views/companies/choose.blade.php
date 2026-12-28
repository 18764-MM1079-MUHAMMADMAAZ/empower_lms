<x-layouts::portal title="Choose a practice">
    <x-ui.page-header title="Choose a practice" />

    @if ($suspendedIn->isNotEmpty())
        <x-ui.alert tone="warning" title="Your access is suspended">You cannot open {{ $suspendedIn->join(', ', ' and ') }} at the moment. Your training records are kept. Ask your practice's admin about it.</x-ui.alert>
    @endif

    @if ($companies->isEmpty())
        <x-ui.empty-state title="No active practice">
            You are not an active member of any practice. Ask your practice's admin, or contact Empower support.
        </x-ui.empty-state>
    @else
        <ul class="grid gap-4 sm:grid-cols-2">
            @foreach ($companies as $company)
                <li>
                    <x-ui.card :title="$company->name">
                        <form method="POST" action="{{ route('companies.switch') }}">
                            @csrf
                            <input type="hidden" name="company" value="{{ $company->id }}">
                            <x-ui.button type="submit">Open<span class="sr-only"> {{ $company->name }}</span></x-ui.button>
                        </form>
                    </x-ui.card>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts::portal>
