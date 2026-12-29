<?php

use App\Modules\Companies\Actions\AskToJoin;
use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Companies\Http\InvitationController;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Companies\Models\JoinRequest;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Integrations\Marketplace\Actions\StartProvisioning;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Services\PartnerTrainingRole;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Everything about the person comes from the server session; the browser only sends a role choice. */
new #[Layout('layouts::guest'), Title('Welcome')] class extends Component
{
    public string $role = '';

    public function mount(): void
    {
        if ($this->identity() === null) {
            $this->redirectRoute(Auth::check() ? 'dashboard' : 'home');
        }
    }

    public function confirm(StartProvisioning $provisioning): void
    {
        $identity = $this->identity();
        abort_if($identity?->practice === null, 403);

        $invitation = $this->invitation($identity);
        [$role, $source] = $this->fixedRole($identity, $invitation) ?? [$this->chosenRole(), TrainingRoleSource::User];

        if (! RateLimiter::attempt('onboarding:'.$identity->subject, 5, fn (): bool => true)) {
            $this->addError('role', 'Please wait a minute and try again.');

            return;
        }

        $provisioning->start($identity, $role, $source, $invitation);
        $this->enterWhenReady();
    }

    public function askToJoin(AskToJoin $ask): void
    {
        $identity = $this->identity();
        abort_unless($identity?->practice !== null && $this->canAsk($identity), 403);

        [$role] = $this->fixedRole($identity, null) ?? [$this->chosenRole()];
        $ask->handle($identity, $role);
    }

    private function canAsk(MarketplaceIdentity $identity): bool
    {
        $request = ProvisioningRequest::latestFor($identity);

        return $request?->status === ProvisioningStatus::Refused
            && $request->refusal->canAskToJoin()
            && $this->invitation($identity) === null
            && in_array(JoinRequest::of($identity)?->status, [null, JoinRequestStatus::Approved], true);
    }

    /**
     * Null when nobody decided the role yet. A role from the partner goes before the one in the invitation.
     *
     * @return array{TrainingRoleKey, TrainingRoleSource}|null
     */
    private function fixedRole(MarketplaceIdentity $identity, ?Invitation $invitation): ?array
    {
        $partner = app(PartnerTrainingRole::class)->for($identity);

        return match (true) {
            $partner !== null => [$partner, TrainingRoleSource::Partner],
            $invitation !== null => [TrainingRoleKey::from($invitation->trainingRole->key), TrainingRoleSource::Manager],
            default => null,
        };
    }

    private function chosenRole(): TrainingRoleKey
    {
        $this->validate(['role' => ['required', Rule::in(array_column(app(PartnerTrainingRole::class)->choices(), 'value'))]], ['role.*' => 'Choose your role.']);

        return TrainingRoleKey::from($this->role);
    }

    private function invitation(MarketplaceIdentity $identity): ?Invitation
    {
        return Invitation::usableBy($identity, session(InvitationController::OPENED));
    }

    /** Called again and again while the queue finishes the setup. */
    public function enterWhenReady(): void
    {
        $identity = $this->identity();

        if ($identity === null) {
            $this->redirectRoute(Auth::check() ? 'dashboard' : 'home');

            return;
        }

        $request = $identity?->practice === null ? null : ProvisioningRequest::latestFor($identity);

        if ($request?->status !== ProvisioningStatus::Completed || $request->user === null) {
            return;
        }

        // The request belongs to the Marketplace user ID that this browser session proved.
        session()->forget([MarketplaceSignInController::PENDING_IDENTITY, MarketplaceSignInController::PENDING_SINCE, InvitationController::OPENED]);
        Auth::login($request->user);
        $request->user->forceFill(['last_login_at' => now()])->save();
        app(CompanyContext::class)->openPractice($request->user, $identity->practice);
        $this->redirectRoute('dashboard');
    }

    private function identity(): ?MarketplaceIdentity
    {
        return MarketplaceSignInController::pendingIdentity();
    }

    public function render(PartnerTrainingRole $partnerRole): View
    {
        $identity = $this->identity();
        $joins = $identity?->practice !== null;
        $invitation = $joins ? $this->invitation($identity) : null;
        $openedId = session(InvitationController::OPENED);

        return $this->view([
            'identity' => $identity,
            'fixedRole' => $joins ? ($this->fixedRole($identity, $invitation)[0] ?? null) : null,
            'choices' => $partnerRole->choices(),
            'request' => $joins ? ProvisioningRequest::latestFor($identity) : null,
            'invitation' => $invitation,
            // Opened an invitation, but signed in with a practice it does not belong to.
            'otherPractice' => $joins && $invitation === null && $openedId !== null && Invitation::query()->whereKey($openedId)
                ->whereHas('company', fn (Builder $company) => $company->where('partner', '!=', $identity->practice->partner)->orWhere('external_practice_id', '!=', $identity->practice->id))->exists(),
            'joinStatus' => $joins && $invitation === null ? JoinRequest::of($identity)?->status : null,
            'canAsk' => $joins && $this->canAsk($identity),
        ]);
    }
};
?>

<div>
    @if ($identity !== null)
        <x-ui.card>
            <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">Welcome, {{ $identity->name }}</h1>

            @if ($identity->practice === null)
                <p class="text-sm text-empower-subtle">You are Empower staff, but you do not have access to Empower LMS yet. Ask a platform admin for it, and give them your Marketplace user ID: <strong class="text-empower-text">{{ $identity->subject }}</strong>.</p>
            @elseif ($request?->status === ProvisioningStatus::Pending)
                <div class="flex flex-col items-center gap-3 text-center" wire:poll.5s="enterWhenReady" role="status">
                    <x-ui.spinner class="size-6 text-navy" />
                    <p class="font-semibold text-navy">We are finishing your setup</p>
                    <p class="text-sm text-empower-subtle">This can take a while when Empower Marketplace is busy. You can close this page and sign in again later.</p>
                </div>
            @else
                @if ($request?->status === ProvisioningStatus::Failed)
                    <x-ui.alert tone="danger" title="We could not finish your setup">The Empower team has been told. You can try again now or sign in again later.</x-ui.alert>
                @endif

                @if ($otherPractice)
                    <x-ui.alert tone="warning" title="Your invitation is for another practice">You signed in with {{ $identity->practice->name }}. To use the invitation, sign out and sign in with the practice that invited you.</x-ui.alert>
                @endif

                @if ($joinStatus === JoinRequestStatus::Open)
                    <x-ui.alert title="You asked to join">Someone who manages {{ $identity->practice->name }} has to approve it. We will then send an email to {{ $identity->email }}.</x-ui.alert>
                @elseif ($joinStatus === JoinRequestStatus::Declined)
                    <x-ui.alert tone="warning" title="Your request was declined">Please talk to your practice's admin. They can still invite you.</x-ui.alert>
                @elseif ($invitation === null && $request?->status === ProvisioningStatus::Refused)
                    <x-ui.alert tone="warning" title="You cannot join yet">{{ $request->refusal->message() }}</x-ui.alert>
                @endif

                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-empower-subtle">Practice</dt><dd class="pt-1 font-medium">{{ $identity->practice->name }}</dd></div>
                    @if ($fixedRole !== null)
                        <div><dt class="text-empower-subtle">Role</dt><dd class="pt-1 font-medium">{{ $fixedRole->label() }}</dd></div>
                    @endif
                </dl>

                @if (! in_array($joinStatus, [JoinRequestStatus::Open, JoinRequestStatus::Declined], true))
                <form wire:key="{{ $canAsk ? 'ask' : 'confirm' }}" wire:submit="{{ $canAsk ? 'askToJoin' : 'confirm' }}" class="flex flex-col gap-4">
                    @if ($fixedRole === null)
                        <x-ui.field name="role" label="Your role" hint="It decides which courses you get." required>
                            <x-ui.select name="role" wire:model="role">
                                <option value="">Choose your role</option>
                                @foreach ($choices as $choice)
                                    <option value="{{ $choice->value }}">{{ $choice->label() }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                    @else
                        @error('role')
                            <p class="text-sm font-medium text-danger">{{ $message }}</p>
                        @enderror
                    @endif

                    <x-ui.button type="submit">{{ $canAsk ? 'Ask to join' : ($request === null || $invitation !== null ? 'Confirm and continue' : 'Try again') }}</x-ui.button>
                </form>
                @endif
            @endif

            <div class="flex flex-wrap gap-2">
                @auth
                    <x-ui.button variant="ghost" :href="route('dashboard')">Go to my other practices</x-ui.button>
                @endauth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-ui.button type="submit" variant="ghost">This is not me: sign out</x-ui.button>
                </form>
            </div>
        </x-ui.card>
    @endif
</div>
