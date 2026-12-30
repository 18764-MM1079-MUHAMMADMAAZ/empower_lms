<?php

use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Global sessions')] class extends Component
{
    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Sessions), 404);

        return $this->view();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Global sessions" description="Classroom training and webinars that Empower holds for every practice.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'session' })">New session</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:session-list />
    <livewire:session-form />
</div>
