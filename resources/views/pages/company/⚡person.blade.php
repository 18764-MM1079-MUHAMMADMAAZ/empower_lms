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
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Person')] class extends Component
{
    #[Locked]
    public int $memberId;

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

    public function makeAdmin(ChangeAccessRole $roles, DecideRoleRequest $decide): void
    {
        $member = $this->member();

        if (! $member->isActive()) {
            $this->addError('request', 'This person is suspended. Reactivate them first.');

            return;
        }

        $request = RoleRequest::query()->where('company_member_id', $member->id)->where('role', AccessRole::CompanyAdmin->value)->where('status', RoleRequestStatus::Pending)->first();

        // Giving the role someone is waiting for is the same as approving their request.
        $request === null ? $roles->grant($member, AccessRole::CompanyAdmin, auth()->user()) : $decide->approve($request, auth()->user());
        $this->notice = "{$member->user->name} is now a Practice Admin.";
    }

    public function saveTrainingRole(ChangeTrainingRole $change): void
    {
        $member = $this->member();
        $this->validate(['trainingRole' => ['required', 'integer']], ['trainingRole.*' => 'Choose a training role.']);
        $role = TrainingRole::query()->where('is_active', true)->findOr((int) $this->trainingRole, fn () => throw ValidationException::withMessages(['trainingRole' => 'Choose a training role.']));
        $change->handle($member, $role, auth()->user());
        $this->notice = "The training role of {$member->user->name} is {$role->name}. Courses for this role are added by the course rules.";
    }

    public function removeAdmin(ChangeAccessRole $roles): void
    {
        $member = $this->member();
        $roles->revoke($member, AccessRole::CompanyAdmin, auth()->user());
        $this->notice = "{$member->user->name} is a learner now.";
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
        $suspensions = $member->suspensions()->with(['starter', 'ender'])->latest('id')->get();

        return $this->view([
            'member' => $member,
            'isAdmin' => in_array(AccessRole::CompanyAdmin, $access->rolesOf($member), true),
            'suspensions' => $suspensions,
            'trainingRoles' => TrainingRole::query()->where(fn ($role) => $role->where('is_active', true)->orWhere('id', $member->training_role_id))->orderBy('name')->get(),
            'canManageMembers' => $access->allows(auth()->user(), $member->company_id, CompanyPermission::ManageMembers),
            'groups' => DB::table('departments')->join('department_members', 'departments.id', '=', 'department_members.department_id')->where('company_member_id', $member->id)->where('status', 'active')->pluck('name')
                ->concat(DB::table('cohorts')->join('cohort_members', 'cohorts.id', '=', 'cohort_members.cohort_id')->where('company_member_id', $member->id)->where('status', 'active')->pluck('name')),
            'canManage' => $manage->allows($member, auth()->user()),
            'suspendedByPractice' => $suspensions->contains(fn (MembershipSuspension $suspension): bool => $suspension->reason === SuspensionReason::RemovedByCompany && $suspension->ended_at === null),
            'canChangeRoles' => $member->user_id !== auth()->id() && $access->allows(auth()->user(), $member->company_id, CompanyPermission::ManageRoles),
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

    @php($canChangeRole = $canChangeRoles && ($isAdmin || $member->isActive()))
    <div @class(['grid items-start gap-6', 'lg:grid-cols-2' => $canManageMembers || $canChangeRole])>
        <x-ui.card data-tour="membership" title="Membership">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-empower-subtle">Status</dt><dd class="pt-1"><x-ui.badge :tone="$member->isActive() ? 'success' : 'danger'">{{ $member->isActive() ? 'Active' : 'Suspended' }}</x-ui.badge></dd></div>
                <div><dt class="text-empower-subtle">Joined</dt><dd class="pt-1">{{ $member->joined_at->local()->format('M j, Y') }}</dd></div>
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
                <div><dt class="text-empower-subtle">Access</dt><dd class="pt-1">{{ ($isAdmin ? AccessRole::CompanyAdmin : AccessRole::Learner)->label() }}</dd></div>
                @if ($groups->isNotEmpty())<div><dt class="text-empower-subtle">Groups</dt><dd class="pt-1">{{ $groups->join(', ') }}</dd></div>@endif
            </dl>

            @if ($canManage)
                <div class="flex flex-wrap gap-2">
                    @if ($suspendedByPractice)
                        <x-ui.button wire:click="reactivate">Reactivate</x-ui.button>
                    @else
                        <x-ui.button variant="danger" wire:click="suspend" wire:confirm.danger="Suspend {{ $member->user->name }}? They cannot open this practice until you reactivate them. Their training records are kept.">Suspend</x-ui.button>
                    @endif
                </div>
            @endif
        </x-ui.card>

        @if ($canManageMembers || $canChangeRole)
            <div class="flex min-w-0 flex-col gap-6">
                @if ($canManageMembers)
                    <x-ui.card title="Training role">
                        <form wire:submit="saveTrainingRole">
                            <x-ui.field name="trainingRole" label="Change the training role" hint="It decides which courses the rules give. It gives no permissions.">
                                <div class="flex gap-2">
                                    <x-ui.select name="trainingRole" wire:model="trainingRole" class="min-w-0">
                                        @foreach ($trainingRoles as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                                    </x-ui.select>
                                    <x-ui.button type="submit" variant="secondary" class="shrink-0">Save training role</x-ui.button>
                                </div>
                            </x-ui.field>
                        </form>
                    </x-ui.card>
                @endif

                @if ($canChangeRole)
                    <x-ui.card data-tour="roles" title="Role in the practice">
                        @error('request')
                            <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
                        @enderror

                        @if ($isAdmin)
                            <p class="max-w-prose text-sm">{{ $member->user->name }} is a Practice Admin: they look after people, courses, enrollments and reports of this practice.</p>
                            <div><x-ui.button variant="secondary" wire:click="removeAdmin" wire:confirm="Make {{ $member->user->name }} a learner? They keep their own training.">Make learner</x-ui.button></div>
                        @else
                            <p class="max-w-prose text-sm">{{ $member->user->name }} is a learner and sees only their own training. A Practice Admin looks after people, courses, enrollments and reports of the whole practice.</p>
                            <div><x-ui.button variant="secondary" wire:click="makeAdmin" wire:confirm="Make {{ $member->user->name }} a Practice Admin? They can then manage everything in this practice.">Make Practice Admin</x-ui.button></div>
                        @endif
                    </x-ui.card>
                @endif
            </div>
        @endif
    </div>

    <livewire:member-training :member-id="$member->id" :key="'training-'.$member->id.'-'.$member->membership_status->value" />

    @if ($suspensions->isNotEmpty())
        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Suspensions</h2>
            <x-ui.table caption="Suspensions">
                <x-slot:head><th scope="col">Reason</th><th scope="col">From</th><th scope="col">Until</th></x-slot:head>
                @foreach ($suspensions as $suspension)
                    <tr wire:key="suspension-{{ $suspension->id }}">
                        <td>{{ $suspension->reason->label() }}</td>
                        <td class="whitespace-nowrap">{{ $suspension->started_at->local()->format('M j, Y') }}<span class="block text-xs text-empower-subtle">{{ $suspension->starter?->name ?? 'Automatic' }}</span></td>
                        <td>
                            @if ($suspension->ended_at === null)
                                <x-ui.badge tone="danger">Still open</x-ui.badge>
                            @else
                                {{ $suspension->ended_at->local()->format('M j, Y') }}<span class="block text-xs text-empower-subtle">{{ $suspension->ender?->name ?? 'Automatic' }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </section>
    @endif
</div>
