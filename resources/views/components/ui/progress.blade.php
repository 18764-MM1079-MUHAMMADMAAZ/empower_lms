@props(['progress', 'label'])

{{-- $progress is an App\Modules\Learning\Data\Progress. --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
    <div role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress->percent() }}" class="h-2 grow overflow-hidden rounded-full bg-neutral-soft">
        <div @class(['h-full rounded-full', $progress->percent() === 100 ? 'bg-success' : 'bg-accent-dark']) style="width: {{ $progress->percent() }}%"></div>
    </div>
    <span class="text-xs font-semibold whitespace-nowrap text-empower-subtle">{{ $progress->percent() }}%</span>
</div>
