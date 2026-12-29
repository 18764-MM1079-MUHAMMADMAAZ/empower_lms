@props(['banners'])

{{-- A slider with one picture at a time. It moves on by itself, except while someone points at it,
     uses it, has paused it, or asked their device for less motion. Swiping is ordinary scrolling. --}}
@if ($banners->isNotEmpty())
    <section aria-label="News from Empower" aria-roledescription="carousel" class="flex flex-col gap-2"
        x-data="{
            current: 0,
            count: {{ $banners->count() }},
            isPaused: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            isHeld: false,
            timer: null,
            init() { if (this.count > 1) { this.timer = setInterval(() => { if (! this.isPaused && ! this.isHeld && ! document.hidden) { this.go(this.current + 1) } }, 7000) } },
            destroy() { clearInterval(this.timer) },
            go(index) {
                const track = this.$refs.track;
                const isCalm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                track.scrollTo({ left: ((index + this.count) % this.count) * track.clientWidth, behavior: isCalm ? 'instant' : 'smooth' });
            },
            follow() { this.current = Math.round(this.$refs.track.scrollLeft / this.$refs.track.clientWidth) },
        }"
        x-on:mouseenter="isHeld = true" x-on:mouseleave="isHeld = false" x-on:focusin="isHeld = true" x-on:focusout="isHeld = false"
        x-on:resize.window.debounce="go(current)">
        <div x-ref="track" x-on:scroll.debounce.50ms="follow()" class="flex snap-x snap-mandatory items-center overflow-x-auto rounded-lg [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($banners as $banner)
                <div wire:key="banner-{{ $banner->id }}" role="group" aria-roledescription="slide" aria-label="{{ $loop->iteration }} of {{ $loop->count }}" class="w-full shrink-0 snap-center" x-bind:inert="current !== {{ $loop->index }}">
                    @if ($banner->link !== null)
                        <a href="{{ $banner->link }}" target="_blank" rel="noopener noreferrer" class="block rounded-lg -outline-offset-2">
                    @endif
                    <img src="{{ $banner->pictureUrl() }}" alt="{{ $banner->description }}" width="{{ $banner->width }}" height="{{ $banner->height }}" class="h-auto w-full rounded-lg">
                    @if ($banner->link !== null)
                        <span class="sr-only">(opens in a new tab)</span></a>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($banners->count() > 1)
            <div class="flex items-center justify-center gap-1">
                <button type="button" x-on:click="go(current - 1)" class="flex size-8 items-center justify-center rounded-lg text-navy hover:bg-neutral-soft">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" /></svg>
                    <span class="sr-only">Previous banner</span>
                </button>
                @foreach ($banners as $banner)
                    <button type="button" wire:key="dot-{{ $banner->id }}" x-on:click="go({{ $loop->index }})" x-bind:aria-current="current === {{ $loop->index }}" class="group flex h-6 min-w-6 items-center justify-center">
                        <span class="h-2 rounded-full transition-all" x-bind:class="current === {{ $loop->index }} ? 'w-6 bg-navy' : 'w-2 bg-empower-field group-hover:bg-navy'"></span>
                        <span class="sr-only">Banner {{ $loop->iteration }}</span>
                    </button>
                @endforeach
                <button type="button" x-on:click="go(current + 1)" class="flex size-8 items-center justify-center rounded-lg text-navy hover:bg-neutral-soft">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7" /></svg>
                    <span class="sr-only">Next banner</span>
                </button>
                <button type="button" x-on:click="isPaused = ! isPaused" class="flex size-8 items-center justify-center rounded-lg text-navy hover:bg-neutral-soft">
                    <svg class="size-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path x-bind:d="isPaused ? 'M7 4l13 8-13 8z' : 'M6 4h4v16H6zM14 4h4v16h-4z'" /></svg>
                    <span class="sr-only" x-text="isPaused ? 'Start moving the banners' : 'Pause the banners'"></span>
                </button>
            </div>
        @endif
    </section>
@endif
