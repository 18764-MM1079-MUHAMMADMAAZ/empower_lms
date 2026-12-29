@props(['facts'])

{{-- What a Moodle holds, and a warning when its practices cannot be linked yet. --}}
@if ($facts !== [])
    <dl class="grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($facts as $name => $number)<div class="flex justify-between gap-3"><dt class="text-empower-subtle">{{ $name }}</dt><dd class="font-semibold tabular-nums">{{ number_format($number) }}</dd></div>@endforeach
    </dl>
    @if (($facts['Practices with a Marketplace code'] ?? 0) < ($facts['Practices'] ?? 0))
        <x-ui.alert tone="warning" title="Some practices have no Marketplace code">{{ $facts['Practices'] - $facts['Practices with a Marketplace code'] }} of {{ $facts['Practices'] }}. They can be imported, but nobody can sign in to them until the Marketplace has written its codes in Moodle and you import again.</x-ui.alert>
    @endif
@endif
