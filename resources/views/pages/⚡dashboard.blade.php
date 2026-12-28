<?php

use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('My training')] class extends Component
{
    public function render(CompanyContext $context): View
    {
        return $this->view(['company' => $context->current()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My training" :description="$company?->name" />

    <x-ui.empty-state title="No courses yet">Courses appear here once they are assigned to you.</x-ui.empty-state>
</div>
