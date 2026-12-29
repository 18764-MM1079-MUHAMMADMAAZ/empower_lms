{{-- One line of numbers, made of x-ui.stat. --}}
<dl {{ $attributes->merge(['class' => 'grid grid-cols-2 gap-x-6 gap-y-4 border-y sm:flex sm:flex-wrap sm:gap-x-0 border-empower-border py-4']) }}>
    {{ $slot }}
</dl>
