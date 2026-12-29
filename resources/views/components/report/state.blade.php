@props(['state' => null])

{{-- One mark of the completion overview. Each state has its own shape, so that it never depends on the colour. Null: not enrolled. --}}
<svg {{ $attributes->merge(['class' => 'size-5 shrink-0']) }} viewBox="0 0 20 20" fill="none" aria-hidden="true">
    @switch($state)
        @case(\App\Modules\Reports\Enums\TrainingState::Finished)
            <circle cx="10" cy="10" r="9" class="fill-success" /><path d="M6 10.5l2.75 2.75L14 7.75" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            @break
        @case(\App\Modules\Reports\Enums\TrainingState::InProgress)
            <circle cx="10" cy="10" r="8" class="fill-white stroke-accent-dark" stroke-width="2" /><path d="M10 5a5 5 0 0 1 0 10z" class="fill-accent-dark" />
            @break
        @case(\App\Modules\Reports\Enums\TrainingState::NotStarted)
            <circle cx="10" cy="10" r="8" class="fill-white stroke-warning-mark" stroke-width="2" />
            @break
        @case(\App\Modules\Reports\Enums\TrainingState::Expired)
            <circle cx="10" cy="10" r="9" class="fill-danger" /><path d="M10 5.500v5.500M10 14v.500" stroke="white" stroke-width="2" stroke-linecap="round" />
            @break
        @default
            <path d="M7 10h6" class="stroke-empower-field" stroke-width="1.5" stroke-linecap="round" />
    @endswitch
</svg>
