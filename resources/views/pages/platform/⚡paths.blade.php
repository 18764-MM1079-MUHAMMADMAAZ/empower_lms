<?php

use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Global learning paths')] class extends Component
{
    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Paths), 404);

        return $this->view();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Global learning paths" description="Several courses in a fixed order. Every practice can enroll its people in them.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'path' })">New path</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:learning-paths />
</div>
