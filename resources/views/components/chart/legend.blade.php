@props(['entries'])

{{-- $entries: name => the class of its colour. A colour never stands without its name. --}}
<ul {{ $attributes->merge(['class' => 'flex flex-wrap gap-x-5 gap-y-1 text-xs text-empower-subtle']) }}>
    @foreach ($entries as $name => $color)
        <li class="flex items-center gap-2"><span aria-hidden="true" class="{{ $color }} size-2.5 shrink-0 rounded-[2px]"></span>{{ $name }}</li>
    @endforeach
</ul>
