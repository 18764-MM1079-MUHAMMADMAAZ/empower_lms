<?php

use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Person')] class extends Component
{
    #[Locked]
    public int $memberId;

    public function mount(CompanyMember $member): void
    {
        $this->memberId = $member->id;
    }

    public function render(CompanyContext $context, CompanyAccess $access): View
    {
        // Only within the open practice, even for someone who manages several.
        $member = CompanyMember::query()->with(['user', 'trainingRole', 'company'])
            ->where('company_id', $context->current()?->id)
            ->findOrFail($this->memberId);
        $this->authorize('view', $member);

        return $this->view(['member' => $member, 'roles' => $access->rolesOf($member)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$member->user->name" :description="$member->user->email">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.people')" wire:navigate>All people</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <x-ui.card title="Membership">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-empower-muted">Status</dt><dd class="pt-1"><x-ui.badge :tone="$member->isActive() ? 'success' : 'danger'">{{ $member->isActive() ? 'Active' : 'Suspended' }}</x-ui.badge></dd></div>
            <div><dt class="text-empower-muted">Joined</dt><dd class="pt-1">{{ $member->joined_at->format('M j, Y') }}</dd></div>
            <div><dt class="text-empower-muted">Training role</dt><dd class="pt-1">{{ $member->trainingRole->name }}</dd></div>
            @if ($member->partner_role_raw !== null)
                <div>
                    <dt class="text-empower-muted">Job at {{ $member->company->partner->label() }}</dt>
                    <dd class="pt-1">
                        {{ $member->partner_role_raw }}
                        @if ($member->hasUnknownPartnerJob())
                            <span class="block text-xs text-empower-muted">Empower LMS does not know this job. Please check that the training role fits.</span>
                        @endif
                    </dd>
                </div>
            @endif
            <div><dt class="text-empower-muted">Access</dt><dd class="pt-1">{{ $roles === [] ? 'Learner' : collect($roles)->map->label()->join(', ') }}</dd></div>
        </dl>
    </x-ui.card>
</div>
