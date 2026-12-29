<?php

use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Practice policies')] class extends Component
{
    public function render(CompanyContext $context): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageCourses', $company);

        return $this->view(['company' => $company]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Practice policies" description="What your people read and confirm, and who has done so.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.reports', ['report' => 'policies'])" wire:navigate>Report</x-ui.button><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'policy' })">New policy</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:policy-list :company-id="$company->id" />
</div>
