<?php

use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Groups')] class extends Component
{
    #[Locked]
    public int $companyId;

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function render(CompanyContext $context): View
    {
        $company = $context->current();
        abort_unless($company?->id === $this->companyId, 419);
        $this->authorize('manageMembers', $company);

        return $this->view();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Groups" description="Put people together, then enroll a whole group at once on the Enrollments page." />
    <div class="grid items-start gap-6 xl:grid-cols-2">
        <livewire:member-groups kind="department" :company-id="$companyId" key="departments" />
        <livewire:member-groups kind="cohort" :company-id="$companyId" key="cohorts" />
    </div>
</div>
