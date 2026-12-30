<?php

use App\Modules\Approvals\Actions\DecideRoleRequest;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** Role requests of one practice, or of all practices for platform admins when no company is given. */
new class extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public ?int $reviewing = null;

    public string $comments = '';

    public string $notice = '';

    public function review(int $requestId): void
    {
        $this->reviewing = $this->requests()->where('status', RoleRequestStatus::Pending)->findOrFail($requestId)->id;
        $this->reset('comments', 'notice');
        $this->resetErrorBag();
    }

    public function close(): void
    {
        $this->reset('reviewing', 'comments');
    }

    public function approve(DecideRoleRequest $decide): void
    {
        $this->decide(fn (RoleRequest $request) => $decide->approve($request, auth()->user(), $this->comments), 'approved');
    }

    public function reject(DecideRoleRequest $decide): void
    {
        $this->decide(fn (RoleRequest $request) => $decide->reject($request, auth()->user(), $this->comments), 'declined');
    }

    private function decide(Closure $decision, string $result): void
    {
        $request = $this->requests()->with('member.user')->findOrFail($this->reviewing);
        $this->validate(['comments' => ['nullable', 'string', 'max:500']]);
        $decision($request);
        $this->close();
        $this->notice = "The request of {$request->member->user->name} is {$result}. They get an email.";
    }

    /**
     * Every action starts here, with the check that belongs to the scope.
     *
     * @return Builder<RoleRequest>
     */
    private function requests(): Builder
    {
        if ($this->companyId === null) {
            abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Approvals), 404);

            return RoleRequest::query();
        }

        $company = app(CompanyContext::class)->current();

        // The practice was switched in another tab: this page is out of date.
        abort_unless($company?->id === $this->companyId, 419);
        $this->authorize('manageRoles', $company);

        return RoleRequest::query()->where('company_id', $company->id);
    }

    public function render(CompanyAccess $access): View
    {
        $with = ['member.user', 'company'];
        $current = $this->reviewing === null ? null : $this->requests()->with($with)->where('status', RoleRequestStatus::Pending)->find($this->reviewing);

        return $this->view([
            'pending' => $this->requests()->with($with)->where('status', RoleRequestStatus::Pending)->oldest('requested_at')->oldest('id')->paginate(25, pageName: 'waiting'),
            'history' => $this->requests()->with([...$with, 'decision.approver'])->where('status', '!=', RoleRequestStatus::Pending)->latest('decided_at')->latest('id')->paginate(25, pageName: 'history'),
            'current' => $current,
            'currentRoles' => $current === null ? [] : $access->rolesOf($current->member),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @if ($current !== null)
        <x-ui.card title="Request of {{ $current->member->user->name }}" wire:key="review-{{ $current->id }}">
            @error('request')
                <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
            @enderror

            <div class="grid items-start gap-6 lg:grid-cols-2">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-empower-subtle">Asks for</dt><dd class="pt-1 font-medium">{{ $current->roleLabel() }}</dd></div>
                    <div><dt class="text-empower-subtle">Has now</dt><dd class="pt-1">{{ $currentRoles === [] ? 'Learner' : collect($currentRoles)->map->label()->join(', ') }}</dd></div>
                    <div><dt class="text-empower-subtle">Practice</dt><dd class="pt-1">{{ $current->company->name }}</dd></div>
                    <div><dt class="text-empower-subtle">Email</dt><dd class="pt-1">{{ $current->member->user->email }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-empower-subtle">Reason</dt><dd class="pt-1 break-words">{{ $current->reason }}</dd></div>
                </dl>

                @if ($current->member->user_id === auth()->id())
                    <div class="flex flex-col items-start gap-3">
                        <x-ui.alert>This is your own request. Someone else has to decide it.</x-ui.alert>
                        <x-ui.button variant="secondary" wire:click="close">Close</x-ui.button>
                    </div>
                @else
                    <div class="flex flex-col gap-4">
                        <x-ui.field name="comments" label="Comment" hint="Optional. The person can read it."><x-ui.textarea name="comments" rows="2" maxlength="500" wire:model="comments" /></x-ui.field>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button wire:click="approve">Approve</x-ui.button>
                            <x-ui.button variant="danger" wire:click="reject">Decline</x-ui.button>
                            <x-ui.button variant="ghost" wire:click="close">Close</x-ui.button>
                        </div>
                    </div>
                @endif
            </div>
        </x-ui.card>
    @endif

    <section data-tour="requests" class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Waiting for a decision</h2>
        @if ($pending->isEmpty())
            <x-ui.empty-state title="Nothing to decide">New requests appear here.</x-ui.empty-state>
        @else
            <x-ui.table caption="Waiting role requests">
                <x-slot:head><th scope="col">Person</th>@if ($companyId === null)<th scope="col">Practice</th>@endif<th scope="col">Asks for</th><th scope="col">Asked on</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
                @foreach ($pending as $request)
                    <tr wire:key="pending-{{ $request->id }}">
                        <td>{{ $request->member->user->name }}<span class="block text-xs text-empower-subtle">{{ $request->member->user->email }}</span></td>
                        @if ($companyId === null)<td>{{ $request->company->name }}</td>@endif
                        <td>{{ $request->roleLabel() }}</td>
                        <td class="whitespace-nowrap">{{ $request->requested_at->local()->format('M j, Y') }}</td>
                        <td class="text-right"><x-ui.button variant="secondary" wire:click="review({{ $request->id }})">Review</x-ui.button></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $pending->links() }}
        @endif
    </section>

    @if ($history->isNotEmpty())
        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Decided</h2>
            <x-ui.table caption="Decided role requests">
                <x-slot:head><th scope="col">Person</th>@if ($companyId === null)<th scope="col">Practice</th>@endif<th scope="col">Asked for</th><th scope="col">Decision</th><th scope="col">Decided by</th></x-slot:head>
                @foreach ($history as $request)
                    <tr wire:key="history-{{ $request->id }}">
                        <td>{{ $request->member->user->name }}</td>
                        @if ($companyId === null)<td>{{ $request->company->name }}</td>@endif
                        <td>{{ $request->roleLabel() }}</td>
                        <td><x-ui.badge :tone="$request->status->tone()">{{ $request->status->label() }}</x-ui.badge>@if ($request->decision?->comments)<span class="block pt-1 text-xs text-empower-subtle">{{ $request->decision->comments }}</span>@endif</td>
                        <td>{{ $request->decision?->approver->name }}<span class="block text-xs text-empower-subtle">{{ $request->decided_at->local()->format('M j, Y') }}</span></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $history->links() }}
        </section>
    @endif
</div>
