{{-- Search and filters above a list. --}}
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-end gap-x-4 gap-y-3 rounded-xl bg-page p-4 *:w-full sm:*:w-auto sm:*:max-w-72 sm:*:min-w-40 sm:*:flex-1']) }}>
    {{ $slot }}
</div>
