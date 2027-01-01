@props(['certificate'])

{{-- One certificate of a learner. The drawing stands for the document; the course itself may be gone or closed to the learner by now. --}}
<li {{ $attributes->class(['flex min-w-0 flex-col overflow-hidden rounded-xl border border-empower-border bg-white']) }}>
    <svg viewBox="0 0 160 72" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" @class(['w-full bg-linear-to-br', 'from-navy-dark to-accent-dark' => ! $certificate->isExpired(), 'from-empower-subtle to-navy-dark' => $certificate->isExpired()])>
        <g stroke="#fff" stroke-width=".75" opacity=".18"><circle cx="80" cy="36" r="46" /><circle cx="80" cy="36" r="62" /><circle cx="80" cy="36" r="78" /></g>
        <rect x="46" y="12" width="68" height="48" rx="2" fill="#fff" />
        <rect x="49" y="15" width="62" height="42" rx="1" class="stroke-accent" stroke-width=".75" />
        <path d="M66 23h28" class="stroke-navy" stroke-width="2.500" /><path d="M59 31h42M64 36h32" class="stroke-empower-border" stroke-width="1.500" /><path d="M56 50h16" class="stroke-empower-field" stroke-width="1" />
        <path d="M95 49v9l4-2.500 4 2.500v-9" class="fill-accent-dark" /><circle cx="99" cy="46" r="6" class="fill-navy stroke-white" stroke-width="1" /><path d="M96.500 46l1.800 1.800 3.200-3.400" stroke="#fff" stroke-width="1.200" />
    </svg>

    <div class="flex grow flex-col gap-4 p-4">
        <div class="flex flex-col gap-1">
            <h2 class="font-medium break-words text-navy">{{ $certificate->course_title }}</h2>
            <p class="text-sm break-words text-empower-subtle">{{ $certificate->company_name }}</p>
        </div>

        <dl class="mt-auto grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm [&_dd]:text-right [&_dt]:text-empower-subtle">
            <dt>Finished</dt><dd>{{ $certificate->completed_at->local()->format('M j, Y') }}</dd>
            <dt>Valid until</dt><dd>@if ($certificate->isExpired())<x-ui.badge tone="danger">Ended {{ $certificate->expires_on->format('M j, Y') }}</x-ui.badge>@else{{ $certificate->expires_on?->format('M j, Y') ?? 'No end' }}@endif</dd>
            <dt>Number</dt><dd class="break-words"><a href="{{ route('certificate.verify', $certificate->number) }}" class="font-medium text-accent-dark hover:underline">{{ $certificate->number }}</a></dd>
        </dl>

        <x-ui.button variant="secondary" :href="route('certificate.download', $certificate)" class="w-full">Download<span class="sr-only"> the certificate for {{ $certificate->course_title }}</span></x-ui.button>
    </div>
</li>
