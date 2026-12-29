<?php

use App\Models\User;
use App\Modules\Approvals\Actions\MakePracticeAdmin;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Actions\ChangePlatformAdmin;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Models\PlatformAdmin;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal')] class extends Component
{
    use WithPagination;

    private const int MOST_FOUND = 20;

    #[Locked]
    public string $name;

    #[Url(except: '')]
    public string $person = '';

    #[Url(except: '')]
    public string $practice = '';

    /** Search in the dialog that gives the role. */
    public string $candidate = '';

    #[Locked]
    public string $notice = '';

    public function mount(string $role): void
    {
        $this->name = $role;
    }

    public function updated(string $property): void
    {
        if ($property !== 'candidate') {
            $this->resetPage();
        }
    }

    /** @param  int  $id  a membership for Practice Admin, a user for Super Admin */
    public function give(int $id, RoleDirectory $roles, MakePracticeAdmin $practiceAdmins, ChangePlatformAdmin $superAdmins): void
    {
        $by = $this->superAdmin();
        // Whoever is not on offer cannot get the role, whatever the browser sends.
        $chosen = $this->candidates($roles)?->with($this->name === RoleDirectory::SUPER_ADMIN ? [] : ['user', 'company'])->find($id);

        if ($chosen === null) {
            throw ValidationException::withMessages(['request' => 'This person cannot get the role now. Search again.']);
        }

        if ($chosen instanceof User) {
            $superAdmins->grant($chosen, $by);
            $this->notice = "{$chosen->name} is now a Super Admin.";
        } else {
            $practiceAdmins->handle($chosen, $by);
            $this->notice = "{$chosen->user->name} is now a Practice Admin of {$chosen->company->name}.";
        }

        $this->candidate = '';
        $this->dispatch('close-modal', name: 'give-role');
    }

    /** @param  int  $id  as shown in the list: a membership, or a grant of Super Admin */
    public function remove(int $id, RoleDirectory $roles, ChangeAccessRole $practiceAdmins, ChangePlatformAdmin $superAdmins): void
    {
        $by = $this->superAdmin();

        if ($this->name === RoleDirectory::SUPER_ADMIN) {
            $user = $roles->superAdmins()->with('user')->find($id)?->user;
            $user === null ?: $superAdmins->revoke($user, $by);
            $this->notice = $user === null ? '' : "{$user->name} is no longer a Super Admin.";
        } elseif ($this->name === AccessRole::CompanyAdmin->value) {
            $member = $roles->members($this->name)->with(['user', 'company'])->find($id);
            $member === null ?: $practiceAdmins->revoke($member, AccessRole::CompanyAdmin, $by);
            $this->notice = $member === null ? '' : "{$member->user->name} is a learner at {$member->company->name} now.";
        } else {
            abort(404);
        }
    }

    private function superAdmin(): User
    {
        $this->notice = '';
        abort_unless(app(PlatformAccess::class)->isAdmin(auth()->user()), 404);

        return auth()->user();
    }

    /** @return Builder<CompanyMember>|Builder<User>|null null when nobody can be given this role by hand */
    private function candidates(RoleDirectory $roles): ?Builder
    {
        return match ($this->name) {
            RoleDirectory::SUPER_ADMIN => $roles->possibleSuperAdmins(),
            AccessRole::CompanyAdmin->value => $roles->possiblePracticeAdmins()->where('user_id', '!=', auth()->id()),
            default => null,
        };
    }

    /** @return Collection<int, CompanyMember|User> */
    private function found(RoleDirectory $roles): Collection
    {
        $candidates = $this->candidates($roles);
        $term = $this->term($this->candidate);

        if ($candidates === null || mb_strlen(trim($this->candidate)) < 2) {
            return collect();
        }

        return $this->name === RoleDirectory::SUPER_ADMIN
            ? $candidates->whereAny(['name', 'email'], 'like', $term)->orderBy('name')->limit(self::MOST_FOUND)->get()
            : $candidates->with(['user:id,name,email', 'company:id,name'])
                ->where(fn (Builder $match) => $match->whereHas('user', fn (Builder $user) => $user->whereAny(['name', 'email'], 'like', $term))->orWhereRelation('company', 'name', 'like', $term))
                ->join('users', 'users.id', '=', 'company_members.user_id')->select('company_members.*')->orderBy('users.name')->orderBy('company_members.id')->limit(self::MOST_FOUND)->get();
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
            'canChange' => $this->candidates($roles) !== null,
            'found' => $this->found($roles),
            'mostFound' => self::MOST_FOUND,
            // The grant alone is not enough: the Marketplace has to confirm it.
            'confirmed' => $isSuperAdmin ? $people->getCollection()->filter(fn (PlatformAdmin $admin): bool => $platform->isAdmin($admin->user))->modelKeys() : [],
        ])->title($role->label);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$role->label" :description="$role->description">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.roles')" wire:navigate>All roles</x-ui.button>@if ($canChange)<x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'give-role' })">Add {{ $role->label }}</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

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
                        @if ($canChange)<th scope="col"><span class="sr-only">Action</span></th>@endif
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
                            @if ($canChange)
                                <td class="text-right">
                                    @if ($entry->user_id === auth()->id())
                                        <span class="text-xs text-empower-subtle">You</span>
                                    @else
                                        <x-ui.button variant="secondary" is-small wire:click="remove({{ $entry->id }})" aria-label="Remove {{ $entry->user->name }}"
                                            wire:confirm.danger="{{ $isSuperAdmin ? 'Remove '.$entry->user->name.' as Super Admin? They lose the Platform pages at once. Their own training stays.' : 'Remove '.$entry->user->name.' as Practice Admin? They become a learner at '.$entry->company->name.'. Their own training stays.' }}">Remove</x-ui.button>
                                    @endif
                                </td>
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

    @if ($canChange)
        <x-ui.modal name="give-role" :title="'Add '.$role->label">
            <p>{{ $isSuperAdmin ? 'A Super Admin can change everything in all practices. Only Empower staff whom the Marketplace has confirmed at sign-in can be found here.' : 'A Practice Admin looks after the people, courses, enrollments and reports of one practice. Only active people of a practice can be found here.' }}</p>
            @error('request')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
            <x-ui.field name="candidate" label="Find a person" :hint="$isSuperAdmin ? 'Name or email, at least 2 letters.' : 'Name, email or practice, at least 2 letters.'">
                <x-ui.input name="candidate" type="search" autocomplete="off" wire:model.live.debounce.300ms="candidate" />
            </x-ui.field>
            <div aria-live="polite">
                @if ($found->isNotEmpty())
                    <ul class="divide-y divide-empower-border border-y border-empower-border">
                        @foreach ($found as $entry)
                            @php($user = $isSuperAdmin ? $entry : $entry->user)
                            <li wire:key="candidate-{{ $entry->id }}" class="flex items-center justify-between gap-3 py-2.5">
                                <span class="min-w-0 break-words"><span class="font-medium">{{ $user->name }}</span>@if (! $isSuperAdmin)<span class="block">{{ $entry->company->name }}</span>@endif<span class="block text-xs text-empower-subtle">{{ $user->email }}</span></span>
                                <x-ui.button variant="secondary" is-small class="shrink-0" wire:click="give({{ $entry->id }})" aria-label="Give role to {{ $user->name }}"
                                    wire:confirm="{{ $isSuperAdmin ? 'Make '.$user->name.' a Super Admin? They can then change everything in all practices.' : 'Make '.$user->name.' a Practice Admin? They can then manage everything at '.$entry->company->name.'.' }}">Give role</x-ui.button>
                            </li>
                        @endforeach
                    </ul>
                    @if ($found->count() === $mostFound)<p class="pt-2 text-xs text-empower-subtle">Only the first {{ $mostFound }} are shown. Type more to narrow it down.</p>@endif
                @elseif (mb_strlen(trim($candidate)) >= 2)
                    <p class="text-empower-subtle">Nobody found who can get this role.</p>
                @endif
            </div>
            <x-slot:actions><x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'give-role' })">Close</x-ui.button></x-slot:actions>
        </x-ui.modal>
    @endif
</div>
