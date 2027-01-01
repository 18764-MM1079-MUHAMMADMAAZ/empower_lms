<?php

use App\Modules\Companies\Enums\Portal;
use App\Modules\Companies\Services\PortalNavigation;
use App\Modules\Notifications\Models\StoredNotification;
use App\Modules\Notifications\Services\NotificationInbox;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Notifications')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $portal = '';

    public function updatedPortal(): void
    {
        $this->resetPage();
    }

    public function openNotification(NotificationInbox $inbox, string $id): void
    {
        $this->redirect($inbox->open(auth()->user(), $id), navigate: true);
    }

    public function readAll(NotificationInbox $inbox): void
    {
        $inbox->readAll(auth()->user(), Portal::tryFrom($this->portal));
    }

    public function render(NotificationInbox $inbox, PortalNavigation $navigation): View
    {
        $portal = Portal::tryFrom($this->portal);

        return $this->view([
            'notifications' => $inbox->of(auth()->user(), $portal)->paginate(20),
            'hasUnread' => $inbox->of(auth()->user(), $portal)->whereNull('read_at')->exists(),
            'portals' => $navigation->for(auth()->user())['portals'],
            'start' => $navigation->start(auth()->user()),
            'days' => StoredNotification::DAYS,
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Notifications" description="New courses, certificates, badges, requests and files. Kept for {{ $days }} days." :back="$start[0]" :back-label="$start[1]">
        @if ($hasUnread)
            <x-slot:actions><x-ui.button variant="secondary" wire:click="readAll">Mark all as read</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>

    @if (count($portals) > 1)
        <x-ui.toolbar>
            <x-ui.field name="portal" label="Show">
                <x-ui.select name="portal" wire:model.live="portal">
                    <option value="">Everything</option>
                    @foreach ($portals as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
        </x-ui.toolbar>
    @endif

    @if ($notifications->isEmpty())
        <x-ui.empty-state title="No notifications">You will see new courses, certificates and requests here.</x-ui.empty-state>
    @else
        <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border" data-tour="notifications">
            @foreach ($notifications as $notification)<li wire:key="notification-{{ $notification->id }}"><x-notification-item :$notification /></li>@endforeach
        </ul>
        {{ $notifications->links() }}
    @endif
</div>
