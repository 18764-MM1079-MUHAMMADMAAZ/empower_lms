<?php

use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Reports of all companies')] class extends Component
{
    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        return $this->view();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Reports of all companies" description="Every practice on Empower LMS together." />
    <livewire:reports />
</div>
