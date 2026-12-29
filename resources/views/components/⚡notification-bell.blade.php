<?php

use App\Modules\Notifications\Services\NotificationInbox;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * It does not ask the server every few seconds: that would keep the session of an unattended
 * computer alive for ever. It looks again when opened and when the person comes back to the window.
 */
new class extends Component
{
    public function openNotification(NotificationInbox $inbox, string $id): void
    {
        $this->redirect($inbox->open(auth()->user(), $id), navigate: true);
    }

    public function readAll(NotificationInbox $inbox): void
    {
        $inbox->readAll(auth()->user());
    }

    public function render(NotificationInbox $inbox): View
    {
        return $this->view([
            'notifications' => $inbox->of(auth()->user())->limit(8)->get(),
            'unread' => auth()->user()->unreadNotifications()->count(),
        ]);
    }
};
?>

<div class="relative" x-data="{ open: false }" data-tour="bell" x-on:click.outside="open = false" x-on:focus.window.throttle.30000ms="$wire.$refresh()"
    x-on:keydown.escape.window="if (open) { open = false; $refs.button.focus() }" x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) open = false">
    <button type="button" x-ref="button" x-on:click="open = ! open; if (open) $wire.$refresh()" x-bind:aria-expanded="open" aria-expanded="false" aria-controls="notifications" aria-label="Notifications{{ $unread > 0 ? ", {$unread} not read" : '' }}"
        class="relative flex size-11 items-center justify-center rounded-lg border border-empower-border bg-white text-navy transition-colors hover:bg-page">
        <svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8a6 6 0 0112 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 003.4 0" /></svg>
        @if ($unread > 0)
            <span aria-hidden="true" class="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full border-2 border-white bg-danger px-1 text-[0.625rem] font-bold text-white">{{ $unread > 9 ? '9+' : $unread }}</span>
        @endif
    </button>

    <div id="notifications" x-cloak x-show="open" x-transition.opacity.duration.150ms
        class="fixed inset-x-3 top-17 z-40 flex max-h-[min(32rem,calc(100vh-6rem))] flex-col overflow-hidden rounded-xl border border-empower-border bg-white shadow-lg sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 sm:w-96">
        <div class="flex min-h-12 items-center justify-between gap-3 border-b border-empower-border px-4">
            <h2 class="text-sm font-semibold text-navy">Notifications</h2>
            @if ($unread > 0)<button type="button" wire:click="readAll" class="min-h-10 text-xs font-semibold text-accent-dark hover:underline">Mark all as read</button>@endif
        </div>
        @if ($notifications->isEmpty())
            <p class="px-4 py-8 text-center text-sm text-empower-subtle">No notifications yet.</p>
        @else
            <ul class="divide-y divide-empower-border overflow-y-auto">
                @foreach ($notifications as $notification)<li wire:key="bell-{{ $notification->id }}"><x-notification-item :$notification /></li>@endforeach
            </ul>
            <a href="{{ route('notifications') }}" wire:navigate class="flex min-h-11 items-center justify-center border-t border-empower-border text-sm font-semibold text-accent-dark hover:bg-page">See all</a>
        @endif
    </div>
</div>
