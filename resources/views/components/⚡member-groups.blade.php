<?php

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Departments\Actions\ManageGroups;
use App\Modules\Departments\Enums\DepartmentStatus;
use App\Modules\Departments\Models\Cohort;
use App\Modules\Departments\Models\Department;
use App\Modules\Departments\Services\DepartmentTree;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The departments or the training groups of the open practice. */
new class extends Component
{
    private const PEOPLE_SHOWN = 20;

    #[Locked]
    public int $companyId;

    /** "department" or "cohort" */
    #[Locked]
    public string $kind;

    #[Locked]
    public ?int $groupId = null;

    public bool $editing = false;

    public string $name = '';

    public string $parent = '';

    public string $find = '';

    /** @var list<string> member IDs */
    public array $people = [];

    public string $manager = '';

    public function add(): void
    {
        $this->company();
        $this->reset('groupId', 'name', 'parent', 'find', 'people', 'manager');
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function open(int $groupId): void
    {
        $group = $this->group($groupId);
        $this->reset('find', 'people', 'manager');
        $this->resetErrorBag();
        $this->groupId = $group->id;
        $this->name = $group->name;
        $this->parent = (string) ($group->parent_id ?? '');
        $this->editing = true;
    }

    public function close(): void
    {
        $this->reset('groupId', 'editing', 'name', 'parent', 'find', 'people', 'manager');
        $this->resetErrorBag();
    }

    public function save(ManageGroups $groups): void
    {
        $company = $this->company();
        $this->validate(['name' => ['required', 'string', 'max:255'], 'parent' => ['nullable', 'integer']]);
        $parentId = $this->kind === 'department' && $this->parent !== '' ? (int) $this->parent : null;

        if ($this->groupId === null) {
            $this->groupId = $groups->create($company, $this->type(), $this->name, $parentId, auth()->user())->id;
        } else {
            $groups->update($this->group($this->groupId), $this->name, $parentId, auth()->user());
        }
    }

    public function archive(ManageGroups $groups): void
    {
        $this->resetErrorBag();
        $groups->archive($this->group($this->groupId ?? 0), auth()->user());
        $this->close();
    }

    public function addPeople(ManageGroups $groups): void
    {
        $group = $this->group($this->groupId ?? 0);
        $this->validate(['people' => ['required', 'array', 'max:500'], 'people.*' => ['integer']], ['people.required' => 'Choose at least one person.']);
        $groups->addMembers($group, array_map(intval(...), $this->people), auth()->user());
        $this->reset('people', 'find');
    }

    public function removePerson(int $memberId, ManageGroups $groups): void
    {
        $this->resetErrorBag();
        $groups->removeMember($this->group($this->groupId ?? 0), $memberId, auth()->user());
    }

    public function appoint(ManageGroups $groups): void
    {
        $department = $this->group($this->groupId ?? 0);
        abort_unless($department instanceof Department, 404);
        $this->validate(['manager' => ['required', 'integer']], ['manager.*' => 'Choose a person.']);
        $groups->appoint($department, (int) $this->manager, auth()->user());
        $this->reset('manager');
    }

    public function dismiss(int $memberId, ManageGroups $groups): void
    {
        $this->resetErrorBag();
        $department = $this->group($this->groupId ?? 0);
        abort_unless($department instanceof Department, 404);
        $groups->dismiss($department, $memberId, auth()->user());
    }

    /** @return class-string<Department|Cohort> */
    private function type(): string
    {
        return $this->kind === 'department' ? Department::class : Cohort::class;
    }

    private function company(): Company
    {
        $company = app(CompanyContext::class)->current();
        abort_unless($company?->id === $this->companyId, 419);
        $this->authorize('manageMembers', $company);

        return $company;
    }

    private function group(int $id): Department|Cohort
    {
        return $this->type()::query()->where('company_id', $this->company()->id)->where('status', DepartmentStatus::Active)->findOrFail($id);
    }

    public function render(DepartmentTree $tree): View
    {
        $company = $this->company();
        $group = $this->groupId === null ? null : $this->group($this->groupId);
        $department = $this->kind === 'department';
        $list = $department
            ? $tree->of($company->id)->map(fn (array $entry): array => ['group' => $entry['department'], 'depth' => $entry['depth']])
            : Cohort::query()->where('company_id', $company->id)->where('status', DepartmentStatus::Active)->withCount('members')->orderBy('name')->orderBy('id')->get()->map(fn (Cohort $cohort): array => ['group' => $cohort, 'depth' => 0]);
        $byName = fn (Builder $members): Builder => $members->join('users', 'users.id', '=', 'company_members.user_id')->orderBy('users.name')->orderBy('company_members.id')->select('company_members.*')->with('user');
        $term = '%'.addcslashes(trim($this->find), '%_\\').'%';
        $chosen = array_filter($this->people, is_numeric(...));
        $below = $group instanceof Department ? $tree->withBelow($company->id, [$group->id]) : [];
        $canAppoint = $group instanceof Department && auth()->user()->can('manageRoles', $company);
        $managers = $group instanceof Department ? $group->managers()->with('user')->get() : collect();
        $inGroup = $group?->members()->pluck('company_members.id') ?? collect();

        return $this->view([
            'department' => $department,
            'word' => $department ? 'department' : 'training group',
            'list' => $list,
            'group' => $group,
            'parents' => $department ? $list->reject(fn (array $entry): bool => in_array($entry['group']->id, $below, true)) : collect(),
            'members' => $group === null ? collect() : $byName($company->members()->getQuery()->whereIn('company_members.id', $inGroup))->get(),
            'candidates' => $group === null ? collect() : $byName($company->members()->getQuery()->where('membership_status', MembershipStatus::Active)->whereNotIn('company_members.id', $inGroup))
                ->where(fn (Builder $either) => $either->whereIn('company_members.id', $chosen)->orWhere('users.name', 'like', $term)->orWhere('users.email', 'like', $term))
                ->limit(self::PEOPLE_SHOWN + count($chosen))->get(),
            'managers' => $managers,
            'canAppoint' => $canAppoint,
            'appointable' => $canAppoint ? $byName($company->members()->getQuery()->where('membership_status', MembershipStatus::Active)->whereNotIn('company_members.id', $managers->modelKeys())->where('company_members.user_id', '!=', auth()->id()))->limit(500)->get() : collect(),
        ]);
    }
};
?>

<x-ui.card :data-tour="'group-'.$kind" :title="$department ? 'Departments' : 'Training groups'">
    <x-slot:actions><x-ui.button variant="secondary" wire:click="add">Add a {{ $word }}</x-ui.button></x-slot:actions>

    @if ($list->isEmpty())
        <p class="text-sm text-empower-subtle">{{ $department ? 'No departments yet. A department can have a manager, who then sees the people in it and their training.' : 'No training groups yet. Use them for people who are trained together, such as new hires.' }}</p>
    @else
        <ul class="flex flex-col divide-y divide-empower-border text-sm">
            @foreach ($list as $entry)
                <li class="flex items-center justify-between gap-4 py-2" wire:key="{{ $kind }}-{{ $entry['group']->id }}" style="padding-left: {{ min($entry['depth'], 6) * 1.25 }}rem">
                    <span class="min-w-0 break-words">{{ $entry['group']->name }}<span class="block text-xs text-empower-subtle">{{ trans_choice('{1} 1 person|[0,*] :count people', $entry['group']->members_count) }}</span></span>
                    <x-ui.button variant="ghost" wire:click="open({{ $entry['group']->id }})">Open<span class="sr-only"> {{ $entry['group']->name }}</span></x-ui.button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($editing)
        <div class="flex flex-col gap-6 rounded-xl border border-empower-border bg-page p-4">
            <form wire:submit="save" class="flex flex-col gap-4">
                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <x-ui.field name="name" :id="$kind.'-name'" :label="'Name of the '.$word" required><x-ui.input name="name" wire:model="name" maxlength="255" /></x-ui.field>
                    @if ($department)
                        <x-ui.field name="parent" label="Part of">
                            <x-ui.select name="parent" wire:model="parent">
                                <option value="">No other department</option>
                                @foreach ($parents as $entry)<option value="{{ $entry['group']->id }}">{{ str_repeat('– ', $entry['depth']) }}{{ $entry['group']->name }}</option>@endforeach
                            </x-ui.select>
                        </x-ui.field>
                    @endif
                </div>
                @error('group')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit">{{ $group === null ? 'Add' : 'Save' }}</x-ui.button>
                    @if ($group !== null)<x-ui.button variant="ghost" wire:click="archive" wire:confirm="Archive {{ $group->name }}? Nobody loses courses or training records.">Archive</x-ui.button>@endif
                    <x-ui.button variant="ghost" wire:click="close">Close</x-ui.button>
                </div>
            </form>

            @if ($group !== null && $department)
                <section class="flex flex-col gap-3 text-sm">
                    <h3 class="font-semibold text-navy">Managers</h3>
                    <p class="text-empower-subtle">They see the people of this department, and of the departments below it, with their training.</p>
                    @foreach ($managers as $held)
                        <div class="flex items-center justify-between gap-4" wire:key="manager-{{ $held->id }}">{{ $held->user->name }}
                            @if ($canAppoint && $held->user_id !== auth()->id())<x-ui.button variant="ghost" wire:click="dismiss({{ $held->id }})">Remove<span class="sr-only"> {{ $held->user->name }} as manager</span></x-ui.button>@endif
                        </div>
                    @endforeach
                    @if ($canAppoint)
                        <form wire:submit="appoint" class="flex max-w-lg flex-col gap-3">
                            <x-ui.field name="manager" label="Add a manager">
                                <x-ui.select name="manager" wire:model="manager"><option value="">Choose a person</option>@foreach ($appointable as $option)<option value="{{ $option->id }}">{{ $option->user->name }}</option>@endforeach</x-ui.select>
                            </x-ui.field>
                            <div><x-ui.button type="submit" variant="secondary">Add manager</x-ui.button></div>
                        </form>
                    @elseif ($managers->isEmpty())
                        <p>Nobody yet. A Practice Admin appoints them.</p>
                    @endif
                </section>
            @endif

            @if ($group !== null)
                <section class="flex flex-col gap-3 text-sm">
                    <h3 class="font-semibold text-navy">People</h3>
                    @if ($members->isEmpty())
                        <p class="text-empower-subtle">Nobody yet.</p>
                    @else
                        <ul class="flex max-h-72 flex-col divide-y divide-empower-border overflow-y-auto">
                            @foreach ($members as $member)
                                <li class="flex items-center justify-between gap-4 py-1" wire:key="in-{{ $member->id }}">
                                    <span class="min-w-0 break-words">{{ $member->user->name }}@unless ($member->isActive()) <x-ui.badge tone="danger">Suspended</x-ui.badge>@endunless</span>
                                    <x-ui.button variant="ghost" wire:click="removePerson({{ $member->id }})">Remove<span class="sr-only"> {{ $member->user->name }}</span></x-ui.button>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <form wire:submit="addPeople" class="flex flex-col gap-3">
                        <x-ui.field name="find" :id="$kind.'-find'" label="Add people: find by name or email"><x-ui.input name="find" type="search" wire:model.live.debounce.300ms="find" /></x-ui.field>
                        <div class="flex max-h-64 flex-col overflow-y-auto rounded-lg border border-empower-field bg-white px-3 py-1">
                            @forelse ($candidates as $member)
                                <label class="flex items-center gap-3 py-1.5" wire:key="out-{{ $member->id }}">
                                    <input type="checkbox" value="{{ $member->id }}" wire:model="people" class="size-4 shrink-0 accent-navy">
                                    <span class="min-w-0 break-words">{{ $member->user->name }}<span class="block text-xs text-empower-subtle">{{ $member->user->email }}</span></span>
                                </label>
                            @empty
                                <p class="py-1.5 text-empower-subtle">Nobody else found.</p>
                            @endforelse
                        </div>
                        @error('people')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                        <div><x-ui.button type="submit" variant="secondary">Add to the {{ $word }}</x-ui.button></div>
                    </form>
                </section>
            @endif
        </div>
    @endif
</x-ui.card>
