<?php

use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Models\Company;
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

        return $this->view(['numbers' => $overview->ofPlatform(), 'behind' => $overview->practicesBehind(), 'tasks' => array_filter([
            ['route' => 'platform.companies', 'parameters' => ['only' => 'not-linked'], 'label' => 'Practices not linked to the Marketplace', 'text' => 'Nobody can sign in to them yet.', 'count' => Company::query()->whereNull('external_practice_id')->count()],
            ['route' => 'platform.approvals', 'label' => 'Role requests to decide', 'text' => 'Their practice has no admin who could.', 'count' => RoleRequest::query()->where('status', RoleRequestStatus::Pending)->count()],
            ['route' => 'platform.setups', 'label' => 'Account setups that failed', 'text' => 'These people are waiting to get in.', 'count' => $attention['setups']],
            ['route' => 'platform.events', 'label' => 'Marketplace events that failed', 'text' => 'Access may be out of date.', 'count' => $attention['events']],
            ['route' => 'platform.reconciliation', 'label' => 'Marketplace comparison: '.($comparison === null ? '' : str($comparison->status->label())->lcfirst()), 'count' => $comparison !== null && ! in_array($comparison->status, [ReconciliationStatus::Completed, ReconciliationStatus::Running], true) ? 1 : 0],
        ], fn (array $task): bool => $task['count'] > 0)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Platform overview" description="All practices on Empower LMS." />

    <section data-tour="tasks" class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Needs attention</h2>
        @if ($tasks === [])
            <x-ui.empty-state title="Nothing is waiting for you">Requests and failures appear here, and in the bell.</x-ui.empty-state>
        @else
            <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border text-sm">
                @foreach ($tasks as $task)
                    <li wire:key="task-{{ $task['route'] }}">
                        <a href="{{ route($task['route'], $task['parameters'] ?? []) }}" wire:navigate class="group flex items-baseline gap-4 px-3 py-3 hover:bg-page">
                            <span class="w-10 shrink-0 text-right text-base font-semibold text-navy tabular-nums">{{ number_format($task['count']) }}</span>
                            <span class="min-w-0"><span class="font-medium text-accent-dark group-hover:underline">{{ $task['label'] }}</span>@isset($task['text'])<span class="block text-empower-subtle">{{ $task['text'] }}</span>@endisset</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">The platform today</h2>
        <x-ui.figures data-tour="numbers">
            @foreach ($numbers as $label => $value)<x-ui.stat :$label :$value wire:key="number-{{ $loop->index }}" />@endforeach
        </x-ui.figures>
    </section>

    @if ($behind->isNotEmpty())
        <section data-tour="behind" class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Practices with the most unfinished training</h2>
            <x-ui.table caption="Practices with the most unfinished training">
                <x-slot:head><x-ui.th>Practice</x-ui.th><x-ui.th class="num">Unfinished</x-ui.th><x-ui.th class="num">Enrollments</x-ui.th><x-ui.th class="w-2/5">Finished</x-ui.th></x-slot:head>
                @foreach ($behind as $practice)
                    <tr wire:key="behind-{{ $loop->index }}">
                        <td><a href="{{ route('platform.reports', ['report' => 'unfinished', 'practice' => $practice['name']]) }}" wire:navigate class="font-medium break-words text-accent-dark hover:underline">{{ $practice['name'] }}</a></td>
                        <td class="num">{{ number_format($practice['open']) }}</td>
                        <td class="num">{{ number_format($practice['progress']->total) }}</td>
                        <td><x-ui.progress :progress="$practice['progress']" :label="'Finished enrollments of '.$practice['name']" class="min-w-32" /></td>
                    </tr>
                @endforeach
            </x-ui.table>
        </section>
    @endif
</div>
