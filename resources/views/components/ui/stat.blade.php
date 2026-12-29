@props(['label', 'value'])

<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col-reverse justify-end gap-0.5 border-empower-border sm:min-w-40 sm:flex-1 sm:border-l sm:px-4 sm:first:border-l-0 sm:first:pl-0']) }}>
    <dt class="text-xs text-empower-subtle">{{ $label }}</dt>
    <dd class="text-xl font-semibold text-navy">{{ is_int($value) ? number_format($value) : $value }}</dd>
</div>
