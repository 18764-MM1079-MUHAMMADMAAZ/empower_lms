<?php

use App\Models\User;
use App\Modules\Roles\Actions\ManageSubAdmin;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Models\SubAdmin;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Only for Super Admins: no PlatformPermission stands for this page. */
new #[Layout('layouts::portal'), Title('Sub-admins')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Locked]
    public string $notice = '';

    public function mount(): void
    {
        $this->notice = (string) session('notice');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function remove(int $id, RoleDirectory $roles, ManageSubAdmin $manage): void
    {
        abort_unless(app(PlatformAccess::class)->isAdmin(auth()->user()), 404);
        $subAdmin = $roles->subAdmins()->with('user')->find($id);
        $subAdmin === null ?: $manage->revoke($subAdmin, auth()->user());
        $this->notice = $subAdmin === null ? '' : "{$subAdmin->user->name} is no longer a sub-admin.";
    }

    public function render(PlatformAccess $platform, RoleDirectory $roles): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
        $subAdmins = $roles->subAdmins()->with(['user', 'grantedBy:id,name'])
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user->whereAny(['name', 'email'], 'like', $term)))
            ->join('users', 'users.id', '=', 'sub_admins.user_id')->select('sub_admins.*')->orderBy('users.name')->orderBy('sub_admins.id')->paginate(25);

        return $this->view([
            'subAdmins' => $subAdmins,
            'all' => count(PlatformPermission::cases()),
            // The grant alone is not enough: the Marketplace has to confirm it.
            'confirmed' => $subAdmins->getCollection()->filter(fn (SubAdmin $subAdmin): bool => $platform->isConfirmed($subAdmin->user))->modelKeys(),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Sub-admins" description="People from Empower who look after a part of the Platform pages. You choose which.">
        <x-slot:actions><x-ui.button :href="route('platform.sub-admin.new')" wire:navigate>Add a sub-admin</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div role="status">@if ($notice !== '')<x-ui.alert tone="success">{{ $notice }}</x-ui.alert>@endif</div>

    @if ($subAdmins->isEmpty() && trim($search) === '')
        <x-ui.empty-state title="No sub-admins yet">Add someone from Empower and tick the pages they may open. Everything else stays closed to them.</x-ui.empty-state>
    @else
        <x-ui.toolbar>
            <x-ui.field name="search" label="Search by name or email"><x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" /></x-ui.field>
        </x-ui.toolbar>
        @if ($subAdmins->isEmpty())
            <x-ui.empty-state title="Nobody found">Try another name or email.</x-ui.empty-state>
        @else
            <x-ui.table caption="Sub-admins">
                <x-slot:head><x-ui.th>Person</x-ui.th><x-ui.th>May open</x-ui.th><x-ui.th>Added</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></x-slot:head>
                @foreach ($subAdmins as $subAdmin)
                    @php($allowed = $subAdmin->allowed())
                    <tr wire:key="sub-admin-{{ $subAdmin->id }}">
                        <td class="break-words"><a href="{{ route('platform.sub-admin', $subAdmin) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $subAdmin->user->name }}</a><span class="block text-xs text-empower-subtle">{{ $subAdmin->user->email }}</span></td>
                        <td class="min-w-56"><span class="font-medium">{{ count($allowed) }} of {{ $all }} pages</span><span class="block max-w-prose text-xs text-empower-subtle">{{ implode(', ', array_map(fn (PlatformPermission $permission): string => $permission->label(), $allowed)) }}</span></td>
                        <td class="whitespace-nowrap">{{ $subAdmin->granted_at->local()->format('M j, Y') }}<span class="block text-xs text-empower-subtle">by {{ $subAdmin->grantedBy->name }}</span></td>
                        <td>@if (in_array($subAdmin->id, $confirmed, true))<x-ui.badge tone="success">Active</x-ui.badge>@else<x-ui.badge tone="warning">Not confirmed by the Marketplace</x-ui.badge>@endif</td>
                        <td><div class="flex justify-end gap-2">
                            <x-ui.button variant="secondary" is-small :href="route('platform.sub-admin', $subAdmin)" wire:navigate aria-label="Change the pages of {{ $subAdmin->user->name }}">Change</x-ui.button>
                            <x-ui.button variant="secondary" is-small wire:click="remove({{ $subAdmin->id }})" aria-label="Remove {{ $subAdmin->user->name }}"
                                wire:confirm.danger="Remove {{ $subAdmin->user->name }} as sub-admin? They lose the Platform pages at once. What they did stays in the audit log.">Remove</x-ui.button>
                        </div></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $subAdmins->links() }}
        @endif
    @endif

    <p class="max-w-prose text-sm text-empower-subtle">“Not confirmed” means that the person has not signed in yet, or that the Marketplace no longer names them as Empower staff. Until then they cannot open anything. Sub-admins cannot add other sub-admins, and have no rights inside a practice.</p>
</div>
