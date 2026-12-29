<?php

use App\Modules\Approvals\Actions\DecideRoleRequest;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Actions\ManageMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\MembershipSuspension;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Actions\ChangeTrainingRole;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Models\TrainingRole;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Person')] class extends Component
{
    /** A department's managers are appointed on the Groups page. */
    private const ROLES = [AccessRole::CompanyAdmin, AccessRole::OfficeManager];

    #[Locked]
    public int $memberId;

    public string $role = '';

    public string $trainingRole = '';

    public string $notice = '';

    public function mount(CompanyMember $member): void
    {
        $this->memberId = $member->id;
        $this->trainingRole = (string) $member->training_role_id;
    }

    public function suspend(ManageMembership $manage): void
    {
        $member = $manage->suspend($this->member(), auth()->user());
        $this->notice = "{$member->user->name} is suspended. Their training records are kept.";
    }

    public function reactivate(ManageMembership $manage): void
    {
        $member = $manage->reactivate($this->member(), auth()->user());
        $this->notice = $member->isActive()
            ? "{$member->user->name} is active again."
            : "Your practice's suspension is lifted, but {$member->user->name} stays suspended for another reason. See below.";
    }

    public function giveRole(ChangeAccessRole $roles, DecideRoleRequest $decide): void
    {
        $member = $this->member();
        $this->validate(['role' => ['required', Rule::in(array_column(self::ROLES, 'value'))]], ['role.*' => 'Choose a role.']);
        $role = AccessRole::from($this->role);

        if (! $member->isActive()) {
            $this->addError('role', 'This person is suspended. Reactivate them first.');

            return;
        }

        $request = RoleRequest::query()->where('company_member_id', $member->id)->where('role', $role)->where('status', RoleRequestStatus::Pending)->first();

        // Giving the role someone is waiting for is the same as approving their request.
        $request === null ? $roles->grant($member, $role, auth()->user()) : $decide->approve($request, auth()->user());
        $this->reset('role');
        $this->notice = "{$member->user->name} is now {$role->label()}.";
    }

    public function saveTrainingRole(ChangeTrainingRole $change): void
    {
        $member = $this->member();
        $this->validate(['trainingRole' => ['required', 'integer']], ['trainingRole.*' => 'Choose a training role.']);
        $role = TrainingRole::query()->where('is_active', true)->findOr((int) $this->trainingRole, fn () => throw ValidationException::withMessages(['trainingRole' => 'Choose a training role.']));
        $change->handle($member, $role, auth()->user());
        $this->notice = "The training role of {$member->user->name} is {$role->name}. Courses for this role are added by the course rules.";
    }

    public function removeRole(string $role, ChangeAccessRole $roles): void
    {
        $member = $this->member();
        $role = AccessRole::tryFrom($role) ?? abort(404);
        $roles->revoke($member, $role, auth()->user());
        $this->notice = "{$member->user->name} is no longer {$role->label()}.";
    }

    /** Only within the open practice, even for someone who manages several. */
    private function member(): CompanyMember
    {
        $this->notice = '';
        $member = CompanyMember::query()->with(['user', 'trainingRole', 'company'])
            ->where('company_id', app(CompanyContext::class)->current()?->id)
            ->findOrFail($this->memberId);
        $this->authorize('view', $member);

        return $member;
    }

    public function render(CompanyAccess $access, ManageMembership $manage): View
    {
        $notice = $this->notice;
        $member = $this->member();
        $this->notice = $notice;
        $roles = $access->rolesOf($member);
        $suspensions = $member->suspensions()->with(['starter', 'ender'])->latest('id')->get();

        return $this->view([
            'member' => $member,
            'roles' => $roles,
            'suspensions' => $suspensions,
            'trainingRoles' => TrainingRole::query()->where(fn ($role) => $role->where('is_active', true)->orWhere('id', $member->training_role_id))->orderBy('name')->get(),
            'canManageMembers' => $access->allows(auth()->user(), $member->company_id, CompanyPermission::ManageMembers),
            'groups' => DB::table('departments')->join('department_members', 'departments.id', '=', 'department_members.department_id')->where('company_member_id', $member->id)->where('status', 'active')->pluck('name')
                ->concat(DB::table('cohorts')->join('cohort_members', 'cohorts.id', '=', 'cohort_members.cohort_id')->where('company_member_id', $member->id)->where('status', 'active')->pluck('name')),
            'canManage' => $manage->allows($member, auth()->user()),
            'suspendedByPractice' => $suspensions->contains(fn (MembershipSuspension $suspension): bool => $suspension->reason === SuspensionReason::RemovedByCompany && $suspension->ended_at === null),
            'canChangeRoles' => $member->user_id !== auth()->id() && $access->allows(auth()->user(), $member->company_id, CompanyPermission::ManageRoles),
            'choices' => array_filter(self::ROLES, fn (AccessRole $role): bool => ! in_array($role, $roles, true)),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$member->user->name" :description="$member->user->email">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.people')" wire:navigate>All people</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    <x-ui.card data-tour="membership" title="Membership">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-empower-subtle">Status</dt><dd class="pt-1"><x-ui.badge :tone="$member->isActive() ? 'success' : 'danger'">{{ $member->isActive() ? 'Active' : 'Suspended' }}</x-ui.badge></dd></div>
            <div><dt class="text-empower-subtle">Joined</dt><dd class="pt-1">{{ $member->joined_at->format('M j, Y') }}</dd></div>
            <div><dt class="text-empower-subtle">Training role</dt><dd class="pt-1">{{ $member->trainingRole->name }}</dd></div>
            @if ($member->partner_role_raw !== null)
                <div>
                    <dt class="text-empower-subtle">Job at {{ $member->company->partner->label() }}</dt>
                    <dd class="pt-1">
                        {{ $member->partner_role_raw }}
                        @if ($member->hasUnknownPartnerJob())
                            <span class="block text-xs text-empower-subtle">Empower LMS does not know this job. Please check that the training role fits.</span>
                        @endif
                    </dd>
                </div>
            @endif
            <div><dt class="text-empower-subtle">Access</dt><dd class="pt-1">{{ $roles === [] ? 'Learner' : collect($roles)->map->label()->join(', ') }}</dd></div>
            @if ($groups->isNotEmpty())<div><dt class="text-empower-subtle">Groups</dt><dd class="pt-1">{{ $groups->join(', ') }}</dd></div>@endif
        </dl>

        @if ($canManageMembers)
            <form wire:submit="saveTrainingRole" class="flex max-w-lg flex-col gap-3">
                <x-ui.field name="trainingRole" label="Change the training role" hint="It decides which courses the rules give. It gives no permissions.">
                    <x-ui.select name="trainingRole" wire:model="trainingRole">
                        @foreach ($trainingRoles as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
                <div><x-ui.button type="submit" variant="secondary">Save training role</x-ui.button></div>
            </form>
        @endif

        @if ($canManage)
            <div class="flex flex-wrap gap-2">
                @if ($suspendedByPractice)
                    <x-ui.button wire:click="reactivate">Reactivate</x-ui.button>
                @else
                    <x-ui.button variant="danger" wire:click="suspend" wire:confirm="Suspend {{ $member->user->name }}? They cannot open this practice until you reactivate them. Their training records are kept.">Suspend</x-ui.button>
                @endif
            </div>
        @endif
    </x-ui.card>

    @if ($canChangeRoles && ($roles !== [] || $member->isActive()))
        <x-ui.card data-tour="roles" title="Access roles">
            @error('request')
                <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
            @enderror

            @if ($roles !== [])
                <ul class="flex flex-col divide-y divide-empower-border text-sm">
                    @foreach ($roles as $held)
                        <li class="flex items-center justify-between gap-4 py-2" wire:key="role-{{ $held->value }}">
                            {{ $held->label() }}
                            <x-ui.button variant="ghost" wire:click="removeRole('{{ $held->value }}')" wire:confirm="Remove the {{ $held->label() }} role from {{ $member->user->name }}?">Remove<span class="sr-only"> {{ $held->label() }}</span></x-ui.button>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($choices !== [] && $member->isActive())
                <form wire:submit="giveRole" class="flex max-w-lg flex-col gap-4">
                    <x-ui.field name="role" label="Give a role" hint="A Company Admin can do everything in this practice. An Office Manager sees the training reports of the whole practice." required>
                        <x-ui.select name="role" wire:model="role">
                            <option value="">Choose a role</option>
                            @foreach ($choices as $choice)
                                <option value="{{ $choice->value }}">{{ $choice->label() }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                    <div><x-ui.button type="submit">Give role</x-ui.button></div>
                </form>
            @endif
        </x-ui.card>
    @endif

    <livewire:member-training :member-id="$member->id" :key="'training-'.$member->id.'-'.$member->membership_status->value" />

    @if ($suspensions->isNotEmpty())
        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Suspensions</h2>
            <x-ui.table caption="Suspensions">
                <x-slot:head><th scope="col">Reason</th><th scope="col">From</th><th scope="col">Until</th></x-slot:head>
                @foreach ($suspensions as $suspension)
                    <tr wire:key="suspension-{{ $suspension->id }}">
                        <td>{{ $suspension->reason->label() }}</td>
                        <td class="whitespace-nowrap">{{ $suspension->started_at->format('M j, Y') }}<span class="block text-xs text-empower-subtle">{{ $suspension->starter?->name ?? 'Automatic' }}</span></td>
                        <td>
                            @if ($suspension->ended_at === null)
                                <x-ui.badge tone="danger">Still open</x-ui.badge>
                            @else
                                {{ $suspension->ended_at->format('M j, Y') }}<span class="block text-xs text-empower-subtle">{{ $suspension->ender?->name ?? 'Automatic' }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </section>
    @endif
</div>
