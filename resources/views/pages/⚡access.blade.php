<?php

use App\Modules\Approvals\Actions\DecideRoleRequest;
use App\Modules\Approvals\Actions\RequestAccessRole;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** One's own access in the open practice, and asking for more. */
new #[Layout('layouts::portal'), Title('My access')] class extends Component
{
    #[Locked]
    public int $companyId;

    public string $reason = '';

    public string $notice = '';

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function ask(RequestAccessRole $ask): void
    {
        $member = $this->member();
        $this->notice = '';
        $this->reason = trim($this->reason);
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        if (! RateLimiter::attempt('role-request:'.$member->id, 3, fn (): bool => true, 86400)) {
            $this->addError('reason', 'You have asked several times today. Please try again tomorrow.');

            return;
        }

        $ask->handle($member, $this->reason);
        $this->reset('reason');
        $this->notice = 'Your request is sent. You get a notification when it is decided.';
    }

    public function withdraw(int $requestId, DecideRoleRequest $decide): void
    {
        $decide->cancel(RoleRequest::query()->where('company_member_id', $this->member()->id)->findOrFail($requestId), auth()->user());
        $this->notice = 'Your request is withdrawn.';
    }

    private function member(): CompanyMember
    {
        // The practice was switched in another tab: this page is out of date.
        abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);

        return CompanyMember::query()->with(['user', 'company', 'trainingRole'])->where('company_id', $this->companyId)->where('user_id', auth()->id())->firstOrFail();
    }

    public function render(CompanyAccess $access): View
    {
        $member = $this->member();
        $isAdmin = in_array(AccessRole::CompanyAdmin, $access->rolesOf($member), true);
        $requests = RoleRequest::query()->with('decision')->where('company_member_id', $member->id)->latest('id')->limit(20)->get();

        return $this->view([
            'member' => $member,
            'isAdmin' => $isAdmin,
            'requests' => $requests,
            'canAsk' => ! $isAdmin && $requests->doesntContain('status', RoleRequestStatus::Pending),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My access" :description="$member->company->name" />

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    <div @class(['grid items-start gap-6', 'lg:grid-cols-2' => $canAsk])>
        <x-ui.card data-tour="current" title="What you have now">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-empower-subtle">Access</dt><dd class="pt-1 font-medium">{{ ($isAdmin ? AccessRole::CompanyAdmin : AccessRole::Learner)->label() }}</dd></div>
                <div><dt class="text-empower-subtle">Training role</dt><dd class="pt-1">{{ $member->trainingRole->name }}</dd></div>
            </dl>
        </x-ui.card>

        @if ($canAsk)
            <x-ui.card data-tour="new" title="Ask to become Practice Admin">
                <p class="text-sm text-empower-subtle">A Practice Admin looks after people, courses and reports of the practice. A Practice Admin of your practice decides; if there is none, Empower does. Your training goes on as before.</p>
                <form wire:submit="ask" class="flex flex-col gap-4">
                    <x-ui.field name="reason" label="Why do you need it?" required><x-ui.textarea name="reason" rows="3" maxlength="500" wire:model="reason" /></x-ui.field>
                    <div><x-ui.button type="submit">Send request</x-ui.button></div>
                </form>
            </x-ui.card>
        @endif
    </div>

    @if ($requests->isNotEmpty())
        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Your requests</h2>
            @error('request')
                <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
            @enderror
            <x-ui.table caption="Your role requests">
                <x-slot:head><th scope="col">Role</th><th scope="col">Asked on</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
                @foreach ($requests as $request)
                    <tr wire:key="request-{{ $request->id }}">
                        <td>{{ $request->roleLabel() }}</td>
                        <td class="whitespace-nowrap">{{ $request->requested_at->local()->format('M j, Y') }}</td>
                        <td><x-ui.badge :tone="$request->status->tone()">{{ $request->status->label() }}</x-ui.badge>@if ($request->decision?->comments)<span class="block pt-1 text-xs text-empower-subtle">{{ $request->decision->comments }}</span>@endif</td>
                        <td class="text-right">
                            @if ($request->status === RoleRequestStatus::Pending)
                                <x-ui.button variant="ghost" wire:click="withdraw({{ $request->id }})" wire:confirm="Withdraw this request?">Withdraw</x-ui.button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </section>
    @endif
</div>
