<?php

use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Learning paths')] class extends Component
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
    <x-ui.page-header title="Learning paths" description="Several courses in a fixed order, such as the first weeks of new staff.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'path' })">New path</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:learning-paths :company-id="$company->id" />
</div>
