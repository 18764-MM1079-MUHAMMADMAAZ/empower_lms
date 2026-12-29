@props(['title' => null])

{{-- A panel: one form, or facts that belong together. Never put one in another. --}}
<section {{ $attributes->merge(['class' => 'flex min-w-0 flex-col rounded-xl border border-empower-border bg-white']) }}>
    @if ($title !== null || isset($actions))
        <div class="flex min-h-13 flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-t-[calc(var(--radius-xl)-1px)] border-b border-empower-border bg-page px-5 py-2.5">
            <h2 class="min-w-0 text-base font-semibold break-words text-navy">{{ $title }}</h2>
            {{ $actions ?? '' }}
        </div>
    @endif

    <div class="flex min-w-0 grow flex-col gap-4 p-5">{{ $slot }}</div>
</section>
