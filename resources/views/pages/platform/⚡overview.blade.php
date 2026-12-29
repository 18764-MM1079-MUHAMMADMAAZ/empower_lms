<?php

use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Services\SystemStatus;
use App\Modules\Reports\Services\Overview;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Platform overview')] class extends Component
{
    public function render(PlatformAccess $platform, Overview $overview, SystemStatus $system): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        $attention = $system->attention();
        $comparison = $attention['run'];

        return $this->view(['numbers' => $overview->ofPlatform(), 'tasks' => array_filter([
            ['route' => 'platform.approvals', 'label' => 'Role requests to decide', 'count' => RoleRequest::query()->where('status', RoleRequestStatus::Pending)->count()],
            ['route' => 'platform.setups', 'label' => 'Account setups that failed', 'count' => $attention['setups']],
            ['route' => 'platform.events', 'label' => 'Marketplace events that failed', 'count' => $attention['events']],
            ['route' => 'platform.reconciliation', 'label' => 'Marketplace comparison: '.($comparison === null ? '' : str($comparison->status->label())->lcfirst()), 'count' => $comparison !== null && ! in_array($comparison->status, [ReconciliationStatus::Completed, ReconciliationStatus::Running], true) ? 1 : 0],
        ], fn (array $task): bool => $task['count'] > 0)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Platform overview" description="All practices on Empower LMS." />

    <dl data-tour="numbers" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($numbers as $label => $value)<x-ui.stat :$label :$value wire:key="number-{{ $loop->index }}" />@endforeach
    </dl>

    <x-ui.card data-tour="tasks" title="Needs somebody">
        @if ($tasks === [])
            <p class="text-sm text-empower-muted">Nothing at the moment.</p>
        @else
            <ul class="flex flex-col divide-y divide-empower-border text-sm">
                @foreach ($tasks as $task)
                    <li wire:key="task-{{ $task['route'] }}"><a href="{{ route($task['route']) }}" wire:navigate class="flex justify-between gap-4 py-3 font-medium text-accent-dark hover:underline"><span>{{ $task['label'] }}</span><x-ui.badge tone="warning">{{ $task['count'] }}</x-ui.badge></a></li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
