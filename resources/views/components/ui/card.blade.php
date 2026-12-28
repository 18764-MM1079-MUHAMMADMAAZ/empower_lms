@props(['title' => null])

<section {{ $attributes->merge(['class' => 'flex flex-col gap-4 rounded-2xl border border-empower-border bg-white p-5 sm:p-6']) }}>
    @if ($title !== null || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-navy">{{ $title }}</h2>
            {{ $actions ?? '' }}
        </div>
    @endif

    {{ $slot }}
</section>
