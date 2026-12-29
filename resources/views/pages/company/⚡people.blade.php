<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Departments\Services\PeopleAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('People')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $companyId;

    #[Url(except: '')]
    public string $search = '';

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(CompanyContext $context, PeopleAccess $people): View
    {
        $company = $context->current();

        // The practice was switched in another tab: this page is out of date.
        abort_unless($company instanceof Company && $company->id === $this->companyId, 419);
        $this->authorize('viewSomeMembers', $company);

        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return $this->view(['all' => auth()->user()->can('viewMembers', $company), 'members' => $people->visible(auth()->user(), $company->id)
            ->with(['user', 'trainingRole'])
            ->whereHas('user', fn (Builder $user) => $user->where(fn (Builder $match) => $match->where('name', 'like', $term)->orWhere('email', 'like', $term)))
            ->join('users', 'users.id', '=', 'company_members.user_id')
            ->orderBy('users.name')->orderBy('company_members.id')
            ->select('company_members.*')
            ->paginate(25)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="People" :description="$all ? 'Everyone in this practice.' : 'The people of the departments you manage.'" />

    <x-ui.field data-tour="search" name="search" label="Search by name or email" class="max-w-sm">
        <x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" />
    </x-ui.field>

    @if ($members->isEmpty())
        <x-ui.empty-state title="Nobody found">Try another name or email.</x-ui.empty-state>
    @else
        <x-ui.table caption="People">
            <x-slot:head><th scope="col">Name</th><th scope="col">Training role</th><th scope="col">Status</th></x-slot:head>
            @foreach ($members as $member)
                <tr wire:key="{{ $member->id }}">
                    <td>
                        <a href="{{ route('company.person', $member) }}" wire:navigate class="font-medium text-accent-dark underline">{{ $member->user->name }}</a>
                        <span class="block text-xs text-empower-muted">{{ $member->user->email }}</span>
                    </td>
                    <td>{{ $member->trainingRole->name }}</td>
                    <td><x-ui.badge :tone="$member->isActive() ? 'success' : 'danger'">{{ $member->isActive() ? 'Active' : 'Suspended' }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $members->links() }}
    @endif
</div>
