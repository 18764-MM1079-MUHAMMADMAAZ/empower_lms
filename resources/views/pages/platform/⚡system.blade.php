<?php

use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Services\SystemStatus;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('System status')] class extends Component
{
    use WithPagination;

    public function render(PlatformAccess $platform, SystemStatus $system): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::System), 404);

        return $this->view([
            'seesEvents' => $platform->allows(auth()->user(), PlatformPermission::Events),
            'seesSetups' => $platform->allows(auth()->user(), PlatformPermission::Setups),
            'seesComparison' => $platform->allows(auth()->user(), PlatformPermission::Reconciliation),
            'connections' => $system->connections(),
            'day' => $system->calls(now()->subDay()->toImmutable()),
            'week' => $system->calls(now()->subWeek()->toImmutable()),
            'attention' => $system->attention(),
            'work' => $system->work(),
            'settings' => $system->settings(),
            'problems' => IntegrationLog::query()->where(fn ($either) => $either->whereNotNull('error_code')->orWhere('http_status', '>=', 400))->latest('id')->simplePaginate(15),
        ]);
    }
};
?>

@php($isSchedulerAlive = $work['scheduler']?->gt(now()->subMinutes(10)) ?? false)
<div class="flex flex-col gap-6">
    <x-ui.page-header title="System status" description="The connection to Empower Marketplace, the work in the background and the settings." />

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <div class="flex min-w-0 flex-col gap-6">
            <x-ui.card data-tour="connection" title="Connection to Empower Marketplace">
                <dl class="flex flex-col gap-3 text-sm">
                    @foreach ($connections as $name => $missing)
                        <div class="flex justify-between gap-4 [&>dd]:shrink-0" wire:key="connection-{{ $loop->index }}">
                            <dt>{{ $name }}@if ($missing !== [])<span class="block text-xs break-words text-empower-subtle">Missing: {{ implode(', ', $missing) }}</span>@endif</dt>
                            <dd><x-ui.badge :tone="$missing === [] ? 'success' : 'warning'">{{ $missing === [] ? 'Set up' : 'Not set up' }}</x-ui.badge></dd>
                        </div>
                    @endforeach
                    <div class="flex justify-between gap-2"><dt>Failed events</dt><dd><x-platform-link :href="$seesEvents ? route('platform.events', ['status' => 'failed']) : null" class="font-medium">{{ $attention['events'] }}</x-platform-link></dd></div>
                    <div class="flex justify-between gap-2"><dt>Failed account setups</dt><dd><x-platform-link :href="$seesSetups ? route('platform.setups') : null" class="font-medium">{{ $attention['setups'] }}</x-platform-link></dd></div>
                    <div class="flex justify-between gap-2"><dt>Last comparison</dt><dd><x-platform-link :href="$seesComparison ? route('platform.reconciliation') : null" class="font-medium">{{ $attention['run'] === null ? 'None yet' : $attention['run']->started_at->local()->format('M j, H:i').', '.$attention['run']->status->label() }}</x-platform-link></dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card title="Calls">
                <x-ui.table caption="Calls to and from Empower Marketplace">
                    <x-slot:head><th scope="col">Period</th><th scope="col" class="num">Calls</th><th scope="col" class="num">Failed</th><th scope="col" class="num">Refused events</th><th scope="col" class="num">Average</th></x-slot:head>
                    @foreach (['Last 24 hours' => $day, 'Last 7 days' => $week] as $name => $numbers)
                        <tr wire:key="calls-{{ $loop->index }}"><td>{{ $name }}</td><td class="num">{{ $numbers['calls'] }}</td><td class="num">{{ $numbers['failed'] }}</td><td class="num">{{ $numbers['refused'] }}</td><td class="num">{{ $numbers['average_ms'] }} ms</td></tr>
                    @endforeach
                </x-ui.table>
            </x-ui.card>
        </div>
        <div class="flex min-w-0 flex-col gap-6">
            <x-ui.card data-tour="work" title="Work in the background">
                <dl class="flex flex-col gap-3 text-sm">
                    <div class="flex justify-between gap-4 [&>dd]:shrink-0">
                        <dt>Scheduler<span class="block text-xs text-empower-subtle">{{ $work['scheduler'] === null ? 'Never seen' : 'Last seen '.$work['scheduler']->diffForHumans() }}</span></dt>
                        <dd><x-ui.badge :tone="$isSchedulerAlive ? 'success' : 'danger'">{{ $isSchedulerAlive ? 'Running' : 'Not running' }}</x-ui.badge></dd>
                    </div>
                    @if ($work['waiting'] !== null)
                        <div class="flex justify-between gap-4 [&>dd]:shrink-0">
                            <dt>Waiting jobs @if ($work['oldest'] !== null)<span class="block text-xs text-empower-subtle">The oldest waits since {{ $work['oldest']->diffForHumans(syntax: true) }}</span>@endif</dt>
                            <dd class="font-medium">{{ $work['waiting'] }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-2"><dt>Failed jobs</dt><dd class="font-medium">{{ $work['failed'] }}</dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card title="Settings">
                <p class="text-sm text-empower-subtle">These are changed on the server.</p>
                <dl class="flex flex-col gap-3 text-sm">
                    @foreach ($settings as $name => $value)
                        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1" wire:key="setting-{{ $loop->index }}"><dt>{{ $name }}</dt><dd class="font-medium break-all">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </x-ui.card>
        </div>
    </div>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Failed calls and refused events</h2>
        @if ($problems->isEmpty())
            <x-ui.empty-state title="No problems">Nothing failed in the last 90 days.</x-ui.empty-state>
        @else
            <x-ui.table caption="Failed calls and refused events">
                <x-slot:head><th scope="col">When</th><th scope="col">What</th><th scope="col">Problem</th><th scope="col">Answer</th><th scope="col">Time</th><th scope="col">Reference</th></x-slot:head>
                @foreach ($problems as $problem)
                    <tr wire:key="problem-{{ $problem->id }}">
                        <td class="whitespace-nowrap">{{ $problem->created_at->local()->format('M j, Y H:i') }}</td>
                        <td>{{ $problem->operation }}<span class="block text-xs text-empower-subtle">{{ $problem->direction }}, try {{ $problem->attempt }}</span></td>
                        <td>{{ str($problem->error_code->value ?? 'refused')->replace('_', ' ') }}</td>
                        <td>{{ $problem->http_status ?? 'None' }}</td>
                        <td>{{ $problem->duration_ms }} ms</td>
                        <td class="text-xs break-all">{{ $problem->correlation_id }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $problems->links() }}
        @endif
    </section>
</div>
