<?php

use App\Modules\Integrations\Marketplace\Actions\StartReconciliation;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Models\ReconciliationRun;
use App\Modules\Integrations\Marketplace\Services\MarketplaceClient;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Marketplace comparison')] class extends Component
{
    use WithPagination;

    #[Url(as: 'run')]
    public ?int $runId = null;

    /** The last run before the one that was asked for here. */
    #[Locked]
    public ?int $askedAfter = null;

    public function show(int $runId): void
    {
        $this->runId = $runId;
        $this->resetPage('items');
    }

    public function start(bool $isDryRun, StartReconciliation $start): void
    {
        $this->resetErrorBag();
        $start->handle(auth()->user(), $isDryRun);
        $this->waitForRun();
    }

    public function approve(int $runId, StartReconciliation $start): void
    {
        $this->resetErrorBag();
        $start->handle(auth()->user(), isDryRun: false, approved: ReconciliationRun::query()->findOrFail($runId));
        $this->waitForRun();
    }

    private function waitForRun(): void
    {
        $this->askedAfter = (int) ReconciliationRun::query()->max('id');
        $this->runId = null;
        $this->resetPage('runs');
    }

    public function render(PlatformAccess $platform, StartReconciliation $start, MarketplaceClient $marketplace): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Reconciliation), 404);

        $runs = ReconciliationRun::query()->with('starter:id,name')->withCount(['items', 'items as open_count' => fn ($item) => $item->where('is_unresolved', true)])->latest('id')->paginate(10, pageName: 'runs');
        $this->askedAfter = $this->askedAfter !== null && ReconciliationRun::query()->where('id', '>', $this->askedAfter)->exists() ? null : $this->askedAfter;
        $run = $this->runId === null ? $runs->first() : ReconciliationRun::query()->find($this->runId);

        return $this->view([
            'runs' => $runs,
            'run' => $run,
            'items' => $run?->items()->with('company:id,name')->orderByDesc('is_unresolved')->orderBy('id')->paginate(25, pageName: 'items'),
            'canApprove' => $run !== null && $start->canApprove($run),
            'isConfigured' => $marketplace->isConfigured(),
            'isRunning' => ReconciliationRun::query()->where('status', ReconciliationStatus::Running)->exists(),
        ]);
    }
};
?>

<div class="flex flex-col gap-6" @if ($isRunning || $askedAfter !== null) wire:poll.5s @endif>
    <x-ui.page-header title="Marketplace comparison" description="Every night the LMS compares who has access with Empower Marketplace and repairs what was missed.">
        <x-slot:actions>
            @if ($isConfigured)
                <x-ui.button variant="secondary" wire:click="start(true)">Only check</x-ui.button>
                <x-ui.button wire:click="start(false)">Compare now</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @unless ($isConfigured)<x-ui.alert tone="warning">The connection to Empower Marketplace is not set up, so nothing is compared.</x-ui.alert>@endunless
    @if ($askedAfter !== null)<x-ui.alert tone="info">The comparison was asked for. It appears below when it starts.</x-ui.alert>@endif
    @error('run')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror

    @if ($runs->isEmpty())
        <x-ui.empty-state title="No comparison yet">The first one runs at 3:30 at night.</x-ui.empty-state>
    @else
        <x-ui.table caption="Comparisons">
            <x-slot:head><th scope="col">Started</th><th scope="col">By</th><th scope="col">Result</th><th scope="col">Differences</th><th scope="col">Open</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
            @foreach ($runs as $row)
                <tr wire:key="run-{{ $row->id }}">
                    <td class="whitespace-nowrap">{{ $row->started_at->local()->format('M j, Y H:i') }}</td>
                    <td>{{ $row->starter->name ?? 'Nightly run' }}{{ $row->is_dry_run ? ' (only a check)' : '' }}</td>
                    <td><x-ui.badge :tone="$row->status->tone()">{{ $row->status->label() }}</x-ui.badge></td>
                    <td>{{ $row->items_count }}</td>
                    <td>{{ $row->open_count }}</td>
                    <td><x-ui.button variant="secondary" wire:click="show({{ $row->id }})">Details<span class="sr-only"> of {{ $row->started_at->local()->format('M j, H:i') }}</span></x-ui.button></td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $runs->links() }}
    @endif

    @if ($run !== null)
        <x-ui.card :title="'Comparison of '.$run->started_at->local()->format('M j, Y H:i')">
            <div class="flex flex-col gap-4">
                @if ($run->problem !== null)<x-ui.alert tone="danger">{{ str($run->problem)->replace('_', ' ')->ucfirst() }}. {{ $run->status === ReconciliationStatus::Stopped ? 'Those listed below were left as they are.' : '' }}</x-ui.alert>@endif
                @if ($run->is_dry_run)<p class="text-sm text-empower-subtle">This was only a check. Nothing was changed.</p>@endif
                @if ($canApprove)
                    <div class="flex flex-wrap items-center gap-3">
                        <x-ui.button variant="danger" wire:click="approve({{ $run->id }})" wire:confirm.danger="Apply it anyway? These practices or people lose their access to the training.">Apply anyway</x-ui.button>
                        <p class="text-sm text-empower-subtle">It compares again and stops if even more would lose access.</p>
                    </div>
                @endif
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($run->counts as $name => $number)
                        <div class="flex justify-between gap-3" wire:key="count-{{ $name }}"><dt class="text-empower-subtle">{{ str($name)->replace(['_', 'lms'], [' ', 'LMS'])->ucfirst() }}</dt><dd class="font-medium">{{ $number }}</dd></div>
                    @endforeach
                </dl>
                @if ($items->isEmpty())
                    <p class="text-sm">No differences.</p>
                @else
                    <x-ui.table caption="Differences">
                        <x-slot:head><th scope="col">What</th><th scope="col">Practice</th><th scope="col">Marketplace ID</th></x-slot:head>
                        @foreach ($items as $item)
                            <tr wire:key="item-{{ $item->id }}">
                                <td>{{ $item->change->label() }} @if ($item->is_unresolved)<x-ui.badge tone="warning">Open</x-ui.badge>@endif</td>
                                <td>{{ $item->company->name ?? '–' }}</td>
                                <td class="break-all">{{ $item->subject }}</td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                    {{ $items->links() }}
                @endif
            </div>
        </x-ui.card>
    @endif
</div>
