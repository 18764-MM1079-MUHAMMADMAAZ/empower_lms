<?php

use App\Models\User;
use App\Modules\Roles\Actions\ManageSubAdmin;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Models\SubAdmin;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Adds a sub-admin, or changes what one may open. Only for Super Admins. */
new #[Layout('layouts::portal')] class extends Component
{
    use TrimsInput;

    private const int MOST_FOUND = 10;

    /** Null while a new one is added. */
    #[Locked]
    public ?int $subAdminId = null;

    /** Whether the person is "known" to the LMS or "new" to it. */
    public string $source = 'known';

    public string $candidate = '';

    public ?int $person = null;

    public string $marketplaceId = '';

    public string $name = '';

    public string $email = '';

    /** @var list<string> values of PlatformPermission */
    public array $chosen = [];

    public function mount(?SubAdmin $subAdmin = null): void
    {
        if ($subAdmin?->exists) {
            $this->subAdminId = $subAdmin->id;
            $this->chosen = array_column($subAdmin->allowed(), 'value');
        }
    }

    public function updatedSource(): void
    {
        $this->resetErrorBag();
    }

    public function save(ManageSubAdmin $manage, RoleDirectory $roles): void
    {
        abort_unless(app(PlatformAccess::class)->isAdmin(auth()->user()), 404);

        if ($this->subAdminId !== null) {
            $subAdmin = $roles->subAdmins()->with('user')->findOrFail($this->subAdminId);
            $manage->change($subAdmin, $this->chosen, auth()->user());
            $this->finish("The pages of {$subAdmin->user->name} are saved.");
        } elseif ($this->source === 'new') {
            $this->trimInput('marketplaceId', 'name', 'email');
            $this->validate([
                'marketplaceId' => ['required', 'string', 'max:100'],
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
            ], attributes: ['marketplaceId' => 'Marketplace user ID']);
            $subAdmin = $manage->addByMarketplaceId($this->marketplaceId, $this->name, $this->email, $this->chosen, auth()->user());
            $this->finish("{$subAdmin->user->name} is a sub-admin. It works once they sign in with their Marketplace account.");
        } else {
            $this->validate(['person' => ['required', 'integer']], ['person.required' => 'Find and choose a person.']);
            $person = $roles->possibleSubAdmins()->find($this->person) ?? throw ValidationException::withMessages(['person' => 'This person cannot become a sub-admin now. Search again.']);
            $subAdmin = $manage->add($person, $this->chosen, auth()->user());
            $this->finish("{$subAdmin->user->name} is now a sub-admin.");
        }
    }

    private function finish(string $notice): void
    {
        session()->flash('notice', $notice);
        $this->redirectRoute('platform.sub-admins', navigate: true);
    }

    /** @return Collection<int, User> the chosen one stays in the list, whatever is searched for */
    private function found(RoleDirectory $roles): Collection
    {
        $term = trim($this->candidate);

        return $roles->possibleSubAdmins()
            ->when($term !== '', fn ($query) => $query->where(fn ($either) => $either->whereAny(['name', 'email'], 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('id', $this->person)))
            ->orderByRaw('id = ? desc', [$this->person])->orderBy('name')->limit(self::MOST_FOUND)->get();
    }

    public function render(PlatformAccess $platform, RoleDirectory $roles): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        $subAdmin = $this->subAdminId === null ? null : $roles->subAdmins()->with(['user', 'grantedBy:id,name'])->findOrFail($this->subAdminId);

        return $this->view([
            'subAdmin' => $subAdmin,
            'found' => $subAdmin === null && $this->source !== 'new' ? $this->found($roles) : collect(),
            'mostFound' => self::MOST_FOUND,
            'groups' => collect(PlatformPermission::cases())->groupBy(fn (PlatformPermission $permission): string => $permission->group()),
        ])->title($subAdmin->user->name ?? 'New sub-admin');
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$subAdmin?->user->name ?? 'New sub-admin'" :description="$subAdmin === null ? 'Choose someone from Empower and the pages they may open.' : 'Sub-admin since '.$subAdmin->granted_at->local()->format('M j, Y').', added by '.$subAdmin->grantedBy->name.'.'">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.sub-admins')" wire:navigate>All sub-admins</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <form wire:submit="save" class="flex flex-col gap-6">
        @if ($subAdmin === null)
            <x-ui.card title="Person" data-tour="person">
                <x-slot:actions><x-ui.segments label="Who it is" property="source" :options="['known' => 'Has signed in before', 'new' => 'Not yet']" :chosen="$source === 'new' ? 'new' : 'known'" /></x-slot:actions>
                @if ($source === 'new')
                    <p class="max-w-prose text-sm text-empower-subtle">When someone from Empower signs in without access, the LMS shows them their Marketplace user ID. Ask them for it.</p>
                    <div class="grid items-start gap-4 sm:grid-cols-3">
                        <x-ui.field name="marketplaceId" label="Marketplace user ID" required><x-ui.input name="marketplaceId" wire:model="marketplaceId" maxlength="100" autocomplete="off" /></x-ui.field>
                        <x-ui.field name="name" label="Name" required><x-ui.input name="name" wire:model="name" maxlength="255" autocomplete="off" /></x-ui.field>
                        <x-ui.field name="email" label="Email" required><x-ui.input name="email" type="email" wire:model="email" maxlength="255" autocomplete="off" /></x-ui.field>
                    </div>
                @else
                    <x-ui.field name="candidate" label="Find a person" hint="Only Empower staff whom the Marketplace has confirmed at sign-in, and who are no admin yet." class="max-w-md"><x-ui.input name="candidate" type="search" autocomplete="off" wire:model.live.debounce.300ms="candidate" /></x-ui.field>
                    <div aria-live="polite">
                        @if ($found->isEmpty())
                            <p class="text-sm text-empower-subtle">Nobody found. If they have never signed in to the LMS, select “Not yet”.</p>
                        @else
                            <fieldset><legend class="sr-only">Person</legend>
                                <div class="grid gap-x-8 gap-y-3 sm:grid-cols-2 xl:grid-cols-3">
                                    @foreach ($found as $user)<x-ui.choice wire:key="person-{{ $user->id }}" type="radio" name="person" value="{{ $user->id }}" wire:model="person" :title="$user->name" :text="$user->email" />@endforeach
                                </div>
                            </fieldset>
                            @if ($found->count() === $mostFound)<p class="pt-3 text-xs text-empower-subtle">Only {{ $mostFound }} are shown. Search for the others.</p>@endif
                        @endif
                    </div>
                    <x-ui.error name="person" />
                @endif
            </x-ui.card>
        @endif

        <x-ui.card title="Pages they may open" data-tour="pages">
            <x-slot:actions>
                <span class="text-sm text-empower-subtle" x-data x-text="$wire.chosen.length + ' of {{ $groups->flatten()->count() }}'"></span>
            </x-slot:actions>
            <p class="max-w-prose text-sm text-empower-subtle">On these pages they can do everything that you can. Pages without a tick do not appear in their menu and cannot be opened.</p>
            <x-ui.error name="chosen" />
            <div class="flex flex-col divide-y divide-empower-border">
                @foreach ($groups as $heading => $permissions)
                    @php($values = $permissions->pluck('value'))
                    <fieldset wire:key="group-{{ $heading }}" class="py-5 first:pt-1 last:pb-1" x-data="{ values: {{ Js::from($values) }}, get isFull() { return this.values.every(value => $wire.chosen.includes(value)) } }">
                        <legend class="contents"><span class="float-left text-sm font-semibold text-navy">{{ $heading }}</span></legend>
                        @if ($permissions->count() > 1)
                            <button type="button" class="float-right text-sm font-medium text-accent-dark hover:underline" x-on:click="$wire.chosen = isFull ? $wire.chosen.filter(value => ! values.includes(value)) : [...new Set([...$wire.chosen, ...values])]"><span x-text="isFull ? 'Clear' : 'Select all'">Select all</span><span class="sr-only"> of {{ $heading }}</span></button>
                        @endif
                        <div class="clear-both grid gap-x-8 gap-y-4 pt-4 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($permissions as $permission)<x-ui.choice wire:key="page-{{ $permission->value }}" name="chosen[]" value="{{ $permission->value }}" wire:model="chosen" :title="$permission->label()" :text="$permission->description()" />@endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <p class="max-w-prose border-t border-empower-border pt-4 text-sm text-empower-subtle">Sub-admins, Roles and Permissions are not in the list. They stay with Super Admins.</p>
        </x-ui.card>

        <div class="sticky bottom-0 z-10 flex gap-3 border-t border-empower-border bg-white py-3">
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $subAdmin === null ? 'Add sub-admin' : 'Save pages' }}</x-ui.button>
            <x-ui.button variant="secondary" :href="route('platform.sub-admins')" wire:navigate>Cancel</x-ui.button>
        </div>
    </form>
</div>
