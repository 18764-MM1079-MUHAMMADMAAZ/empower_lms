<?php

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Services\PracticeCourses;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\SortsTable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('All companies')] class extends Component
{
    use SortsTable, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    /** One of the options of the page; anything else shows all. */
    #[Url(except: '')]
    public string $only = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'only'], true)) {
            $this->resetPage();
        }
    }

    /** @return array<string, string> */
    protected function sortable(): array
    {
        return ['name' => 'name', 'practice' => 'external_practice_id', 'state' => 'state_code', 'people' => 'members_count'];
    }

    public function render(PlatformAccess $platform, PracticeCourses $practiceCourses): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Companies), 404);

        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        $companies = Company::query()
            ->withCount('members')
            ->withExists(['entitlements as has_training' => fn ($entitlement) => $entitlement->effective()])
            ->where(fn ($match) => $match->where('name', 'like', $term)->orWhere('external_practice_id', 'like', $term));

        match ($this->only) {
            'package' => $companies->whereHas('entitlements', fn ($entitlement) => $entitlement->effective()),
            'no-package' => $companies->whereDoesntHave('entitlements', fn ($entitlement) => $entitlement->effective()),
            'not-linked' => $companies->whereNull('external_practice_id'),
            'suspended' => $companies->where('status', CompanyStatus::Suspended),
            default => null,
        };

        $companies = $this->sorted($companies, 'id')->paginate(25);

        return $this->view(['seesReports' => $platform->allows(auth()->user(), PlatformPermission::Reports), 'companies' => $companies, 'courses' => $practiceCourses->counts($companies->getCollection()->pluck('id')), 'sorting' => $this->sorting()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="All companies" description="Every practice on Empower LMS. Open one to see and assign its courses." />

    <x-ui.toolbar data-tour="search">
        <x-ui.field name="search" label="Search by name or practice ID"><x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" /></x-ui.field>
        <x-ui.field name="only" label="Show">
            <x-ui.select name="only" wire:model.live="only">
                @foreach (['' => 'All companies', 'package' => 'With a training package', 'no-package' => 'Without a training package', 'not-linked' => 'Not linked to the Marketplace', 'suspended' => 'Suspended'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
    </x-ui.toolbar>

    @if ($companies->isEmpty())
        <x-ui.empty-state title="No companies found">Try another name or practice ID, or show all companies.</x-ui.empty-state>
    @else
        <x-ui.table caption="Companies">
            <x-slot:head><x-ui.th sort="name" :$sorting>Name</x-ui.th><x-ui.th>Partner</x-ui.th><x-ui.th sort="practice" :$sorting>Practice ID</x-ui.th><x-ui.th sort="state" :$sorting>State</x-ui.th><x-ui.th sort="people" :$sorting class="num">People</x-ui.th><x-ui.th class="num">Courses</x-ui.th><x-ui.th>Training package</x-ui.th><x-ui.th>Status</x-ui.th></x-slot:head>
            @foreach ($companies as $company)
                <tr wire:key="{{ $company->id }}">
                    <td><a href="{{ route('platform.company', $company) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $company->name }}</a></td>
                    @if ($company->external_practice_id === null)
                        <td colspan="2"><x-ui.badge tone="warning">Not linked to the Marketplace yet</x-ui.badge></td>
                    @else
                        <td>{{ $company->partner->label() }}</td>
                        <td>{{ $company->external_practice_id }}</td>
                    @endif
                    <td>{{ $company->state_code ?? '–' }}</td>
                    <td class="num">@if ($company->members_count > 0)<x-platform-link :href="$seesReports ? route('platform.reports', ['practice' => $company->name]) : null" class="font-medium">{{ number_format($company->members_count) }}<span class="sr-only"> people of {{ $company->name }}</span></x-platform-link>@else 0 @endif</td>
                    <td class="num">{{ $courses[$company->id] }}</td>
                    <td><x-ui.badge :tone="$company->has_training ? 'success' : 'neutral'">{{ $company->has_training ? 'Active' : 'None' }}</x-ui.badge></td>
                    <td><x-ui.badge :tone="$company->status === CompanyStatus::Active ? 'success' : 'danger'">{{ $company->status === CompanyStatus::Active ? 'Active' : 'Suspended' }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $companies->links() }}
    @endif
</div>
