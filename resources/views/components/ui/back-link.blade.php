@props(['href'])

{{-- To the page that this one belongs to, by its name. It stands above the title, on the left. --}}
<a href="{{ $href }}" wire:navigate {{ $attributes->class(['-ml-1 inline-flex min-h-8 max-w-full items-center gap-1 self-start rounded-lg pr-2 text-sm font-medium text-accent-dark hover:underline']) }}><svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg><span class="truncate"><span class="sr-only">Back to </span>{{ $slot }}</span></a>
