<?php

use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('All role requests')] class extends Component
{
    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Approvals), 404);

        return $this->view();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="All role requests" description="Practices normally decide these themselves. Practices without a Practice Admin need you." />
    <livewire:role-requests />
</div>
