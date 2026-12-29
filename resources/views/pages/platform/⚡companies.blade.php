<?php

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('All companies')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return $this->view(['companies' => Company::query()
            ->withCount('members')
            ->withExists(['entitlements as has_training' => fn ($entitlement) => $entitlement->effective()])
            ->where(fn ($match) => $match->where('name', 'like', $term)->orWhere('external_practice_id', 'like', $term))
            ->orderBy('name')->orderBy('id')
            ->paginate(25)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="All companies" description="Every practice on Empower LMS." />

    <x-ui.field data-tour="search" name="search" label="Search by name or practice ID" class="max-w-sm">
        <x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" />
    </x-ui.field>

    @if ($companies->isEmpty())
        <x-ui.empty-state title="No companies found">Try another name or practice ID.</x-ui.empty-state>
    @else
        <x-ui.table caption="Companies">
            <x-slot:head><th scope="col">Name</th><th scope="col">Partner</th><th scope="col">Practice ID</th><th scope="col">State</th><th scope="col">People</th><th scope="col">Training package</th><th scope="col">Status</th></x-slot:head>
            @foreach ($companies as $company)
                <tr wire:key="{{ $company->id }}">
                    <td class="font-medium">{{ $company->name }}</td>
                    @if ($company->external_practice_id === null)
                        <td colspan="2"><x-ui.badge tone="warning">From Moodle, not linked to the Marketplace yet</x-ui.badge></td>
                    @else
                        <td>{{ $company->partner->label() }}</td>
                        <td>{{ $company->external_practice_id }}</td>
                    @endif
                    <td>{{ $company->state_code ?? '—' }}</td>
                    <td>{{ $company->members_count }}</td>
                    <td><x-ui.badge :tone="$company->has_training ? 'success' : 'neutral'">{{ $company->has_training ? 'Active' : 'None' }}</x-ui.badge></td>
                    <td><x-ui.badge :tone="$company->status === CompanyStatus::Active ? 'success' : 'danger'">{{ $company->status === CompanyStatus::Active ? 'Active' : 'Suspended' }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $companies->links() }}
    @endif
</div>
