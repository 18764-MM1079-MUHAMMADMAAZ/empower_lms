<?php

use App\Modules\Policies\Models\Policy;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Global policy')] class extends Component
{
    #[Locked]
    public int $policyId;

    public function mount(Policy $policy): void
    {
        $this->policyId = $policy->id;
    }

    /** The title may be new. */
    #[On('policy-saved')]
    public function refreshTitle(): void {}

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Policies), 404);

        return $this->view(['policy' => Policy::query()->whereNull('owner_company_id')->findOrFail($this->policyId)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$policy->title" description="A policy from Empower, for the people of every practice.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.policies')" wire:navigate>All global policies</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:policy-editor :policy-id="$policy->id" />
</div>
