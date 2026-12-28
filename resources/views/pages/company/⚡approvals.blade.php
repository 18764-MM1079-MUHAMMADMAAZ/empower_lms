<?php

use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Role requests')] class extends Component
{
    public function render(CompanyContext $context): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageRoles', $company);

        return $this->view(['company' => $company]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Role requests" description="People in this practice who need more access." />
    <livewire:role-requests :company-id="$company->id" />
</div>
