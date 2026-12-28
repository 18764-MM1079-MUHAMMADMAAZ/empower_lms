@props(['tone' => 'info', 'title' => null])

<div role="{{ $tone === 'danger' ? 'alert' : 'status' }}" {{ $attributes->class([
    'flex flex-col gap-1 rounded-xl px-4 py-3 text-sm',
    match ($tone) {
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning',
        'danger' => 'bg-danger-soft text-danger',
        'info' => 'bg-info-soft text-info',
    },
]) }}>
    @if ($title !== null)
        <p class="font-semibold">{{ $title }}</p>
    @endif
    <div>{{ $slot }}</div>
</div>
