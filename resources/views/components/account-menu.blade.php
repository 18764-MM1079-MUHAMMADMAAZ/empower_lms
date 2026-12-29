@props(['company' => null, 'canSwitch' => false])

@php
    $user = auth()->user();
    $words = preg_split('/\s+/u', trim($user->name), -1, PREG_SPLIT_NO_EMPTY);
    $initials = Str::upper(Str::substr($words[0] ?? '', 0, 1).(count($words) > 1 ? Str::substr(end($words), 0, 1) : ''));
    $item = 'flex min-h-10 w-full items-center px-4 text-left text-sm font-medium hover:bg-page';
@endphp

<div class="relative" x-data="{ open: false }" data-tour="account" x-on:click.outside="open = false"
    x-on:keydown.escape.window="if (open) { open = false; $refs.button.focus() }" x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) open = false">
    <button type="button" x-ref="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-expanded="false" aria-controls="account-menu" aria-label="Account of {{ $user->name }}"
        class="flex h-11 items-center gap-2 rounded-lg border border-empower-border bg-white px-2 text-sm font-semibold text-navy transition-colors hover:bg-page sm:px-3">
        <span aria-hidden="true" class="flex size-7 shrink-0 items-center justify-center rounded-full bg-navy text-xs font-bold text-white">{{ $initials ?: '?' }}</span>
        <span class="hidden max-w-48 min-w-0 flex-col text-left leading-tight md:flex">
            <span class="truncate">{{ $user->name }}</span>
            @if ($company !== null)<span class="truncate text-xs font-normal text-empower-subtle">{{ $company->name }}</span>@endif
        </span>
        <svg class="size-3.5 shrink-0 transition-transform" x-bind:class="open && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
    </button>

    <div id="account-menu" x-cloak x-show="open" x-transition.opacity.duration.150ms class="absolute right-0 z-40 mt-2 w-72 max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-xl border border-empower-border bg-white shadow-lg">
        <div class="flex flex-col gap-0.5 border-b border-empower-border px-4 py-3 text-sm">
            <p class="font-semibold break-words text-navy">{{ $user->name }}</p>
            <p class="text-xs break-words text-empower-subtle">{{ $user->email }}</p>
            @if ($company !== null)<p class="pt-1 text-xs font-medium break-words text-empower-text">{{ $company->name }}</p>@endif
        </div>
        <div class="py-1">
            <a href="{{ route('profile') }}" wire:navigate class="{{ $item }} text-empower-text">Profile</a>
            <a href="{{ route('notifications') }}" wire:navigate class="{{ $item }} text-empower-text">Notifications</a>
            @if ($canSwitch)<a href="{{ route('companies.choose') }}" class="{{ $item }} text-empower-text">Switch practice</a>@endif
        </div>
        <form method="POST" action="{{ route('logout') }}" class="border-t border-empower-border py-1">
            @csrf
            <button type="submit" class="{{ $item }} text-danger">Sign out</button>
        </form>
    </div>
</div>
