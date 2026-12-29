<?php

use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Practice logo')] class extends Component
{
    public function render(CompanyContext $context): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageMembers', $company);

        return $this->view(['company' => $company]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Practice logo" description="Shows your people that this training belongs to {{ $company->name }}." />
    <livewire:practice-logo :company-id="$company->id" />
</div>
