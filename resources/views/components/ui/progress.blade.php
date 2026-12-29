@props(['progress', 'label'])

{{-- $progress is an App\Modules\Learning\Data\Progress. --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
    <div role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress->percent() }}" class="h-1.5 grow overflow-hidden rounded-[2px] bg-neutral-soft">
        <div @class(['h-full', $progress->percent() === 100 ? 'bg-success' : 'bg-accent-dark']) style="width: {{ $progress->percent() }}%"></div>
    </div>
    <span class="w-9 text-right text-xs font-medium whitespace-nowrap tabular-nums text-empower-subtle">{{ $progress->percent() }}%</span>
</div>
