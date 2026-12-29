@props(['tone' => 'info', 'title' => null])

<div role="{{ $tone === 'danger' ? 'alert' : 'status' }}" {{ $attributes->class([
    'flex flex-col gap-1 rounded-lg border px-4 py-3 text-sm text-empower-text',
    match ($tone) {
        'success' => 'border-success/40 bg-success-soft/50',
        'warning' => 'border-warning/40 bg-warning-soft/60',
        'danger' => 'border-danger/40 bg-danger-soft/50',
        'info' => 'border-navy/25 bg-info-soft',
    },
]) }}>
    @if ($title !== null)
        <p @class(['font-semibold', match ($tone) {
            'success' => 'text-success',
            'warning' => 'text-warning',
            'danger' => 'text-danger',
            'info' => 'text-navy',
        }])>{{ $title }}</p>
    @endif
    <div>{{ $slot }}</div>
</div>
