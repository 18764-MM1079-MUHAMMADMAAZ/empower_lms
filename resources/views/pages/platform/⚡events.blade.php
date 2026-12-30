<?php

use App\Modules\Integrations\Marketplace\Actions\RetryWebhookEvent;
use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Marketplace events')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function retry(int $eventId, RetryWebhookEvent $retry): void
    {
        $retry->handle(WebhookEvent::query()->findOrFail($eventId), auth()->user());
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Events), 404);

        return $this->view([
            'events' => WebhookEvent::query()->select(['id', 'external_event_id', 'type', 'reason', 'status', 'attempts', 'last_error', 'received_at', 'processed_at', 'updated_at'])
                ->when(WebhookStatus::tryFrom($this->status), fn ($query, WebhookStatus $status) => $query->where('status', $status))->latest('id')->paginate(25),
            'counts' => WebhookEvent::query()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status'),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Marketplace events" description="Changes that Empower Marketplace reported. Finished ones are kept for 90 days." />

    <x-ui.toolbar>
        <x-ui.field name="status" label="Status">
            <x-ui.select name="status" wire:model.live="status">
                <option value="">All</option>
                @foreach (WebhookStatus::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }} ({{ $counts[$option->value] ?? 0 }})</option>@endforeach
            </x-ui.select>
        </x-ui.field>
    </x-ui.toolbar>

    @if ($events->isEmpty())
        <x-ui.empty-state title="No events">Nothing was received, or nothing with this status.</x-ui.empty-state>
    @else
        <x-ui.table caption="Marketplace events">
            <x-slot:head><th scope="col">Event</th><th scope="col">Received</th><th scope="col">Status</th><th scope="col">Last problem</th><th scope="col" class="num">Tries</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
            @foreach ($events as $event)
                <tr wire:key="event-{{ $event->id }}">
                    <td class="font-medium">{{ $event->type }}<span class="block text-xs font-normal break-all text-empower-subtle">{{ $event->reason === null ? '' : str($event->reason)->replace('_', ' ').', ' }}{{ $event->external_event_id }}</span></td>
                    <td class="whitespace-nowrap">{{ $event->received_at->local()->format('M j, Y H:i') }}</td>
                    <td><x-ui.badge :tone="$event->status->tone()">{{ $event->status->label() }}</x-ui.badge></td>
                    <td>{{ $event->last_error === null ? '–' : str($event->last_error)->replace('_', ' ') }}</td>
                    <td class="num">{{ $event->attempts }}</td>
                    <td>@if ($event->canRetry())<x-ui.button variant="secondary" wire:click="retry({{ $event->id }})">Try again<span class="sr-only">: {{ $event->external_event_id }}</span></x-ui.button>@endif</td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $events->links() }}
    @endif
</div>
