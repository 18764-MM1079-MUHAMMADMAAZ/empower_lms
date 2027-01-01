@props(['badge', 'earnedAt' => null])

{{-- One App\Modules\Badges\Enums\Badge: in colour with its date, or grey with what to do for it. --}}
<li {{ $attributes->class(['flex min-w-0 flex-col overflow-hidden rounded-xl border border-empower-border bg-white text-center']) }}>
    <div class="flex grow flex-col items-center gap-2 px-5 pt-6 pb-5">
        <svg viewBox="0 0 72 72" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" @class(['size-18', 'text-accent-dark' => $earnedAt !== null, 'text-empower-field' => $earnedAt === null])>
            @if ($earnedAt !== null)
                <path d="M62.500 27.500a28 28 0 1 1-18-18" stroke-width="2" /><path d="M57 9v8M53 13h8" stroke-width="2" />
            @else
                <circle cx="36" cy="36" r="28" stroke-width="2" stroke-dasharray="4 5" />
            @endif
            <path d="{{ $badge->drawing() }}" transform="translate(20.400 20.400) scale(1.300)" stroke-width="1.540" @class(['fill-info-soft' => $earnedAt !== null]) />
        </svg>
        <h3 class="mt-1 font-semibold text-navy">{{ $badge->label() }}</h3>
        <p class="text-sm text-balance text-empower-subtle">{{ $earnedAt !== null ? $badge->praise() : $badge->task() }}</p>
    </div>
    @if ($earnedAt !== null)
        <p class="border-t border-dashed border-empower-field/50 bg-info-soft px-4 py-3 text-sm text-empower-text">Earned {{ $earnedAt->local()->format('M j, Y') }}</p>
    @endif
</li>
