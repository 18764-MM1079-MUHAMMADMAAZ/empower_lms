<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Reports\Services\ReportAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Reports')] class extends Component
{
    #[Locked]
    public int $companyId;

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function render(ReportAccess $access): View
    {
        abort_if($access->kinds(auth()->user(), $this->companyId) === [], 403);

        return $this->view();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Reports" description="Training in this practice." />
    <livewire:reports :company-id="$companyId" />
</div>
