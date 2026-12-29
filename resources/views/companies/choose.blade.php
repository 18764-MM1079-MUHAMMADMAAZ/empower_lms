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
        <ul class="max-w-2xl divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border">
            @foreach ($companies as $company)
                <li class="flex items-center justify-between gap-4 px-3 py-3">
                    <span class="min-w-0 font-medium break-words text-navy">{{ $company->name }}</span>
                    <form method="POST" action="{{ route('companies.switch') }}">
                        @csrf
                        <input type="hidden" name="company" value="{{ $company->id }}">
                        <x-ui.button type="submit" variant="secondary">Open<span class="sr-only"> {{ $company->name }}</span></x-ui.button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts::portal>
