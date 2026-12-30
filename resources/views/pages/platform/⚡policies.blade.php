<?php

use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Global policies')] class extends Component
{
    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Policies), 404);

        return $this->view(['seesReports' => $platform->allows(auth()->user(), PlatformPermission::Reports)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Global policies" description="What the people of every practice read and confirm.">
        <x-slot:actions>@if ($seesReports)<x-ui.button variant="secondary" :href="route('platform.reports', ['report' => 'policies'])" wire:navigate>Report</x-ui.button>@endif <x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'policy' })">New policy</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:policy-list />
</div>
