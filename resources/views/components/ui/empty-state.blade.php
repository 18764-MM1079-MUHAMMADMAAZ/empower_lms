@props(['title'])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center gap-2 rounded-2xl border border-dashed border-empower-field bg-white px-6 py-12 text-center']) }}>
    <p class="font-semibold text-navy">{{ $title }}</p>
    <div class="max-w-md text-sm text-empower-muted">{{ $slot }}</div>
    @isset($actions)
        <div class="flex flex-wrap justify-center gap-2 pt-2">{{ $actions }}</div>
    @endisset
</div>
