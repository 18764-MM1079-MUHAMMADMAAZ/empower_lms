<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Departments\Services\PeopleAccess;
use App\Support\SortsTable;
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
    use SortsTable, WithPagination;

    #[Locked]
    public int $companyId;

    #[Url(except: '')]
    public string $search = '';

    /** @return array<string, string> */
    protected function sortable(): array
    {
        return ['name' => 'users.name', 'role' => 'training_roles.name', 'status' => 'company_members.membership_status', 'joined' => 'company_members.joined_at'];
    }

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

        $members = $people->visible(auth()->user(), $company->id)
            ->with(['user', 'trainingRole'])
            ->whereHas('user', fn (Builder $user) => $user->where(fn (Builder $match) => $match->where('name', 'like', $term)->orWhere('email', 'like', $term)))
            ->join('users', 'users.id', '=', 'company_members.user_id')
            ->join('training_roles', 'training_roles.id', '=', 'company_members.training_role_id')
            ->select('company_members.*');

        return $this->view([
            'all' => auth()->user()->can('viewMembers', $company),
            'canInvite' => auth()->user()->can('manageMembers', $company),
            'members' => $this->sorted($members, 'company_members.id')->paginate(25),
            'sorting' => $this->sorting(),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="People" :description="$all ? 'Everyone in this practice.' : 'The people of the departments you manage.'">
        @if ($canInvite)
            <x-slot:actions><x-ui.button :href="route('company.invitations')" wire:navigate>Invite people</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>

    <x-ui.toolbar data-tour="search">
        <x-ui.field name="search" label="Search by name or email"><x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" /></x-ui.field>
    </x-ui.toolbar>

    @if ($members->isEmpty())
        <x-ui.empty-state title="Nobody found">Try another name or email.</x-ui.empty-state>
    @else
        <x-ui.table caption="People">
            <x-slot:head><x-ui.th sort="name" :$sorting>Name</x-ui.th><x-ui.th sort="role" :$sorting>Training role</x-ui.th><x-ui.th sort="joined" :$sorting>Joined</x-ui.th><x-ui.th sort="status" :$sorting>Status</x-ui.th></x-slot:head>
            @foreach ($members as $member)
                <tr wire:key="{{ $member->id }}">
                    <td>
                        <a href="{{ route('company.person', $member) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $member->user->name }}</a>
                        <span class="block text-xs text-empower-subtle">{{ $member->user->email }}</span>
                    </td>
                    <td>{{ $member->trainingRole->name }}</td>
                    <td class="whitespace-nowrap">{{ $member->joined_at?->local()->format('M j, Y') ?? '–' }}</td>
                    <td><x-ui.badge :tone="$member->isActive() ? 'success' : 'danger'">{{ $member->isActive() ? 'Active' : 'Suspended' }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $members->links() }}
    @endif
</div>
