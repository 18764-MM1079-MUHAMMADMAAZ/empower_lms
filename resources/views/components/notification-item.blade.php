@props(['notification'])

{{-- One notification, as a button that opens its page. The component around it needs the action openNotification. --}}
<button type="button" wire:click="openNotification('{{ $notification->id }}')" {{ $attributes->class(['flex w-full gap-3 px-4 py-3 text-left transition-colors hover:bg-page data-loading:opacity-60', 'bg-info-soft/60' => $notification->read_at === null]) }}>
    <span aria-hidden="true" @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-accent-dark' => $notification->read_at === null])></span>
    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
        <span class="text-sm font-semibold break-words text-navy">@if ($notification->read_at === null)<span class="sr-only">Not read: </span>@endif{{ $notification->data['title'] }}</span>
        <span class="text-sm break-words text-empower-text">{{ $notification->data['message'] }}</span>
        <span class="text-xs text-empower-subtle">{{ \App\Modules\Companies\Enums\Portal::from($notification->data['portal'])->label() }} · {{ $notification->created_at->diffForHumans() }}</span>
    </span>
</button>
