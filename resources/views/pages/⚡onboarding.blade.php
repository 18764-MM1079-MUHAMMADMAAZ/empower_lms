<?php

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

    public function confirm(StartProvisioning $provisioning, PartnerTrainingRole $partnerRole): void
    {
        $identity = $this->identity();
        abort_if($identity?->practice === null, 403);

        $fixed = $partnerRole->for($identity);

        if ($fixed === null) {
            $this->validate(['role' => ['required', Rule::in(array_column($partnerRole->choices(), 'value'))]], ['role.*' => 'Choose your role.']);
        }

        if (! RateLimiter::attempt('onboarding:'.$identity->subject, 5, fn (): bool => true)) {
            $this->addError('role', 'Please wait a minute and try again.');

            return;
        }

        $provisioning->start($identity, $fixed ?? TrainingRoleKey::from($this->role), $fixed === null ? TrainingRoleSource::User : TrainingRoleSource::Partner);
        $this->enterWhenReady();
    }

    /** Called again and again while the queue finishes the setup. */
    public function enterWhenReady(): void
    {
        $identity = $this->identity();
        $request = $identity?->practice === null ? null : ProvisioningRequest::latestFor($identity);

        if ($request?->status !== ProvisioningStatus::Completed || $request->user === null) {
            return;
        }

        // The request belongs to the Marketplace user ID that this browser session proved.
        session()->forget(MarketplaceSignInController::PENDING_IDENTITY);
        Auth::login($request->user);
        $request->user->forceFill(['last_login_at' => now()])->save();
        app(CompanyContext::class)->openPractice($request->user, $identity->practice);
        $this->redirectRoute('dashboard');
    }

    private function identity(): ?MarketplaceIdentity
    {
        $claims = session(MarketplaceSignInController::PENDING_IDENTITY);

        return is_array($claims) ? MarketplaceIdentity::fromClaims($claims) : null;
    }

    public function render(PartnerTrainingRole $partnerRole): View
    {
        $identity = $this->identity();

        return $this->view([
            'identity' => $identity,
            'fixedRole' => $identity === null ? null : $partnerRole->for($identity),
            'choices' => $partnerRole->choices(),
            'request' => $identity?->practice === null ? null : ProvisioningRequest::latestFor($identity),
        ]);
    }
};
?>

<div>
    @if ($identity !== null)
        <x-ui.card>
            <h1 class="text-center text-2xl font-bold text-navy">Welcome, {{ $identity->name }}</h1>

            @if ($identity->practice === null)
                <p class="text-center text-sm text-empower-muted">You are Empower staff, but you do not have access to Empower LMS yet. Ask a platform admin for it, and give them your Marketplace user ID: <strong class="text-empower-text">{{ $identity->subject }}</strong>.</p>
            @elseif ($request?->status === ProvisioningStatus::Pending)
                <div class="flex flex-col items-center gap-3 text-center" wire:poll.5s="enterWhenReady" role="status">
                    <x-ui.spinner class="size-6 text-navy" />
                    <p class="font-semibold text-navy">We are finishing your setup</p>
                    <p class="text-sm text-empower-muted">This can take a while when Empower Marketplace is busy. You can close this page and sign in again later.</p>
                </div>
            @else
                @if ($request?->status === ProvisioningStatus::Failed)
                    <x-ui.alert tone="danger" title="We could not finish your setup">The Empower team has been told. You can try again now or sign in again later.</x-ui.alert>
                @endif

                @if ($request?->status === ProvisioningStatus::Refused)
                    <x-ui.alert tone="warning" title="You cannot join yet">{{ $request->refusal->message() }}</x-ui.alert>
                @endif

                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-empower-muted">Practice</dt><dd class="pt-1 font-medium">{{ $identity->practice->name }}</dd></div>
                    @if ($fixedRole !== null)
                        <div><dt class="text-empower-muted">Role</dt><dd class="pt-1 font-medium">{{ $fixedRole->label() }}</dd></div>
                    @endif
                </dl>

                <form wire:submit="confirm" class="flex flex-col gap-4">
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

                    <x-ui.button type="submit">{{ $request === null ? 'Confirm and continue' : 'Try again' }}</x-ui.button>
                </form>
            @endif

            <div class="flex flex-wrap justify-center gap-2">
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
