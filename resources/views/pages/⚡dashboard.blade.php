<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Entitlements\Services\AccessDecision;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('My training')] class extends Component
{
    public function render(CompanyContext $context, AccessDecision $decision): View
    {
        $company = $context->current() ?? abort(403);

        return $this->view(['company' => $company, 'access' => $decision->for(auth()->user(), $company)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My training" :description="$company->name" />

    @if ($access->isAllowed())
        <x-ui.empty-state title="No courses yet">Courses appear here once they are assigned to you.</x-ui.empty-state>
    @else
        <x-ui.alert tone="warning" title="Training is not available right now">{{ $access->message() }}</x-ui.alert>
    @endif
</div>
