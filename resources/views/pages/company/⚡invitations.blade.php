<?php

use App\Modules\Companies\Actions\DecideJoinRequest;
use App\Modules\Companies\Actions\InviteMember;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Services\PartnerTrainingRole;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Invitations')] class extends Component
{
    use TrimsInput, WithPagination;

    #[Locked]
    public int $companyId;

    public string $name = '';

    public string $email = '';

    public string $role = '';

    public string $notice = '';

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function invite(InviteMember $invite, PartnerTrainingRole $roles): void
    {
        $company = $this->company();
        $this->trimInput('name', 'email', 'role');
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', InviteMember::EMAIL_RULE, 'max:255'],
            'role' => ['required', Rule::in(array_column($roles->choices(), 'value'))],
        ], ['role.*' => 'Choose a training role.']);

        if (! RateLimiter::attempt('invite:'.auth()->id(), 100, fn (): bool => true, 3600)) {
            $this->addError('email', 'You have sent many invitations. Please wait an hour and continue.');

            return;
        }

        $invitation = $invite->handle($company, $this->name, $this->email, TrainingRoleKey::from($this->role), auth()->user());
        $this->reset('name', 'email', 'role');
        $this->dispatch('close-modal', name: 'invite');
        $this->notice = "The invitation to {$invitation->email} is on its way.";
    }

    public function resend(int $invitationId, InviteMember $invite): void
    {
        $this->resetErrorBag();
        $invitation = $this->company()->invitations()->findOrFail($invitationId);
        $invite->resend($invitation, auth()->user());
        $this->notice = "A new invitation to {$invitation->email} is on its way. The earlier link no longer works.";
    }

    public function cancel(int $invitationId, InviteMember $invite): void
    {
        $this->resetErrorBag();
        $invitation = $this->company()->invitations()->findOrFail($invitationId);
        $invite->cancel($invitation, auth()->user());
        $this->notice = "The invitation to {$invitation->email} is cancelled.";
    }

    public function approve(int $requestId, DecideJoinRequest $decide): void
    {
        $this->resetErrorBag();
        $request = $this->company()->joinRequests()->findOrFail($requestId);
        $decide->approve($request, auth()->user());
        $this->notice = "{$request->name} can join now and gets an email.";
    }

    public function decline(int $requestId, DecideJoinRequest $decide): void
    {
        $this->resetErrorBag();
        $request = $this->company()->joinRequests()->findOrFail($requestId);
        $decide->decline($request, auth()->user());
        $this->notice = "The request of {$request->name} is declined.";
    }

    /** Every action starts here: the practice must still be the open one, and the user its manager. */
    private function company(): Company
    {
        $this->notice = '';
        $company = app(CompanyContext::class)->current();

        // The practice was switched in another tab: this page is out of date.
        abort_unless($company instanceof Company && $company->id === $this->companyId, 419);
        $this->authorize('manageMembers', $company);

        return $company;
    }

    public function render(PartnerTrainingRole $roles): View
    {
        $notice = $this->notice;
        $company = $this->company();
        $this->notice = $notice;

        return $this->view([
            'choices' => $roles->choices(),
            'requests' => $company->joinRequests()->with('trainingRole')->where('status', JoinRequestStatus::Open)->oldest('requested_at')->limit(100)->get(),
            'invitations' => $company->invitations()->with('trainingRole')->where('status', InvitationStatus::Open)->latest('id')->paginate(25),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Invitations" description="Decide who joins this practice.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.bulk-upload')" wire:navigate>Upload a list</x-ui.button><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'invite' })">Invite a person</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @foreach (['invitation', 'request'] as $key)
        @error($key)
            <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
        @enderror
    @endforeach

    @if ($requests->isNotEmpty())
        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Asking to join</h2>
            <x-join-requests :$requests />
        </section>
    @endif

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Waiting for an answer</h2>
        @if ($invitations->isEmpty())
            <x-ui.empty-state title="No open invitations">People who accepted are on the People page.</x-ui.empty-state>
        @else
            <x-ui.table caption="Open invitations">
                <x-slot:head><th scope="col">Person</th><th scope="col">Training role</th><th scope="col">Works until</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
                @foreach ($invitations as $invitation)
                    <tr wire:key="invitation-{{ $invitation->id }}">
                        <td>{{ $invitation->name }}<span class="block text-xs text-empower-subtle">{{ $invitation->email }}</span></td>
                        <td>{{ $invitation->trainingRole->name }}</td>
                        <td>
                            @if ($invitation->isUsable())
                                {{ $invitation->expires_at->local()->format('M j, Y') }}
                            @else
                                <x-ui.badge tone="warning">Expired</x-ui.badge>
                            @endif
                        </td>
                        <td>
                            <div class="flex flex-wrap justify-end gap-2">
                                <x-ui.button variant="secondary" wire:click="resend({{ $invitation->id }})">Send again</x-ui.button>
                                <x-ui.button variant="ghost" wire:click="cancel({{ $invitation->id }})" data-confirm="Cancel invitation" data-dismiss="Keep it" wire:confirm.danger="Cancel the invitation of {{ $invitation->name }}?">Cancel</x-ui.button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>

            {{ $invitations->links() }}
        @endif
    </section>

    <x-ui.modal name="invite" title="Invite a person" submit="invite" isWide>
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <x-ui.field name="name" label="Name" required><x-ui.input name="name" wire:model="name" maxlength="255" placeholder="First and last name" autocomplete="off" /></x-ui.field>
            <x-ui.field name="email" label="Email" required><x-ui.input name="email" type="email" wire:model="email" maxlength="255" placeholder="name@example.com" autocomplete="off" /></x-ui.field>
            <x-ui.field name="role" label="Training role" hint="It decides which courses they get." required>
                <x-ui.select name="role" wire:model="role">
                    <option value="">Choose a role</option>
                    @foreach ($choices as $choice)
                        <option value="{{ $choice->value }}">{{ $choice->label() }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
        </div>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'invite' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Send invitation</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
