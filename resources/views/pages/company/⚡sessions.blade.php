<?php

use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Sessions')] class extends Component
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
    <x-ui.page-header title="Sessions" description="Classroom training and webinars: dates, places and who came.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'session' })">New session</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:session-list :company-id="$company->id" />
    <livewire:session-form :company-id="$company->id" />
</div>
