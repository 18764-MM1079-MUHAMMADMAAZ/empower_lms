@props(['banners'])

{{-- One picture at a time. It never moves by itself: people read the courses below it. --}}
@if ($banners->isNotEmpty())
    <section aria-label="News from Empower" x-data="{ current: 0, count: {{ $banners->count() }} }" class="flex flex-col gap-2">
        @foreach ($banners as $banner)
            <div wire:key="banner-{{ $banner->id }}" x-show="current === {{ $loop->index }}" @unless ($loop->first) x-cloak @endunless>
                @if ($banner->link !== null)
                    <a href="{{ $banner->link }}" target="_blank" rel="noopener noreferrer" class="block rounded-lg">
                @endif
                <img src="{{ $banner->pictureUrl() }}" alt="{{ $banner->description }}" width="{{ $banner->width }}" height="{{ $banner->height }}" @unless ($loop->first) loading="lazy" @endunless class="h-auto w-full rounded-lg">
                @if ($banner->link !== null)
                    <span class="sr-only">(opens in a new tab)</span></a>
                @endif
            </div>
        @endforeach

        @if ($banners->count() > 1)
            <div class="flex items-center justify-end gap-2 text-sm text-empower-subtle">
                <span aria-live="polite"><span x-text="current + 1">1</span> of {{ $banners->count() }}</span>
                <x-ui.button variant="ghost" x-on:click="current = (current + count - 1) % count">Previous<span class="sr-only"> banner</span></x-ui.button>
                <x-ui.button variant="ghost" x-on:click="current = (current + 1) % count">Next<span class="sr-only"> banner</span></x-ui.button>
            </div>
        @endif
    </section>
@endif
