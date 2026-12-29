<?php

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal')] class extends Component
{
    use WithPagination;

    #[Locked]
    public string $name;

    #[Url(except: '')]
    public string $person = '';

    #[Url(except: '')]
    public string $practice = '';

    public function mount(string $role): void
    {
        $this->name = $role;
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    private function term(string $text): string
    {
        return '%'.addcslashes(trim($text), '%_\\').'%';
    }

    public function render(PlatformAccess $platform, RoleDirectory $roles): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        $role = $roles->all()->get($this->name) ?? abort(404);
        $isSuperAdmin = $this->name === RoleDirectory::SUPER_ADMIN;
        $byPerson = fn (Builder $query): Builder => $query->when(trim($this->person) !== '', fn (Builder $q) => $q->whereHas('user', fn (Builder $user) => $user->where(fn (Builder $match) => $match->where('name', 'like', $this->term($this->person))->orWhere('email', 'like', $this->term($this->person)))));

        $people = $isSuperAdmin
            ? $byPerson($roles->superAdmins()->with(['user', 'grantedBy:id,name']))->orderBy('granted_at')->orderBy('id')->paginate(25)
            : $byPerson($roles->members($this->name)->with(['user:id,name,email', 'company:id,name']))
                ->when(trim($this->practice) !== '', fn (Builder $query) => $query->whereHas('company', fn (Builder $company) => $company->where('name', 'like', $this->term($this->practice))))
                ->join('users', 'users.id', '=', 'company_members.user_id')->select('company_members.*')->orderBy('users.name')->orderBy('company_members.id')->paginate(25);

        return $this->view([
            'role' => $role,
            'isSuperAdmin' => $isSuperAdmin,
            'people' => $people,
            // The grant alone is not enough: the Marketplace has to confirm it.
            'confirmed' => $isSuperAdmin ? $people->getCollection()->filter(fn (PlatformAdmin $admin): bool => $platform->isAdmin($admin->user))->modelKeys() : [],
        ])->title($role->label);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$role->label" :description="$role->description">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.roles')" wire:navigate>All roles</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="grid items-start gap-6 xl:grid-cols-3">
        <section data-tour="people" class="flex min-w-0 flex-col gap-3 xl:col-span-2">
            <h2 class="text-base font-semibold text-navy">People <span class="text-sm font-normal text-empower-subtle">({{ number_format($people->total()) }})</span></h2>
            <x-ui.toolbar>
                <x-ui.field name="person" label="Person"><x-ui.input name="person" type="search" wire:model.live.debounce.300ms="person" /></x-ui.field>
                @if (! $isSuperAdmin)<x-ui.field name="practice" label="Practice"><x-ui.input name="practice" type="search" wire:model.live.debounce.300ms="practice" /></x-ui.field>@endif
            </x-ui.toolbar>
            @if ($people->isEmpty())
                <x-ui.empty-state title="Nobody found">{{ trim($person.$practice) === '' ? 'Nobody has this role.' : 'Try another name or practice.' }}</x-ui.empty-state>
            @else
                <x-ui.table :caption="'People with the role '.$role->label">
                    <x-slot:head>
                        <th scope="col">Person</th>
                        @if ($isSuperAdmin)<th scope="col">Since</th><th scope="col">Given by</th>@else<th scope="col">Practice</th>@endif
                        <th scope="col">Status</th>
                    </x-slot:head>
                    @foreach ($people as $entry)
                        <tr wire:key="person-{{ $entry->id }}">
                            <td class="font-medium break-words">{{ $entry->user->name }}<span class="block text-xs font-normal text-empower-subtle">{{ $entry->user->email }}</span></td>
                            @if ($isSuperAdmin)
                                <td class="whitespace-nowrap">{{ $entry->granted_at->local()->format('M j, Y') }}</td>
                                <td>{{ $entry->grantedBy->name ?? 'On the server' }}</td>
                                <td>@if (in_array($entry->id, $confirmed, true))<x-ui.badge tone="success">Active</x-ui.badge>@else<x-ui.badge tone="warning">Not confirmed by the Marketplace</x-ui.badge>@endif</td>
                            @else
                                <td><a href="{{ route('platform.company', $entry->company_id) }}" wire:navigate class="text-accent-dark hover:underline">{{ $entry->company->name }}</a></td>
                                <td><x-ui.badge :tone="$entry->membership_status === MembershipStatus::Active ? 'success' : 'danger'">{{ $entry->membership_status === MembershipStatus::Active ? 'Active' : 'Suspended' }}</x-ui.badge></td>
                            @endif
                        </tr>
                    @endforeach
                </x-ui.table>
                {{ $people->links() }}
            @endif
        </section>

        <x-ui.card title="Permissions" data-tour="permissions">
            @if ($isSuperAdmin)<p class="text-sm text-empower-subtle">In every practice, and also all Platform pages.</p>@elseif ($role->permissions === [])<p class="text-sm text-empower-subtle">None in the practice. Learners see only their own courses, certificates and history.</p>@endif
            <ul class="flex flex-col gap-3 text-sm">
                @foreach (CompanyPermission::cases() as $permission)
                    <li class="flex gap-2.5"><x-permission-mark :is-allowed="$role->allows($permission)" /><span class="min-w-0"><span class="font-medium">{{ $permission->label() }}</span><span class="block text-xs text-empower-subtle">{{ $permission->description() }}</span></span></li>
                @endforeach
            </ul>
        </x-ui.card>
    </div>
</div>
