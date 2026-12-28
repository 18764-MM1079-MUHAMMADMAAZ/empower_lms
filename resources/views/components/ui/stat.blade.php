@props(['label', 'value'])

<div {{ $attributes->merge(['class' => 'flex flex-col-reverse justify-end gap-1 rounded-2xl border border-empower-border bg-white p-5']) }}>
    <dt class="text-sm text-empower-subtle">{{ $label }}</dt>
    <dd class="text-3xl font-bold text-navy">{{ is_int($value) ? number_format($value) : $value }}</dd>
</div>
