<?php

use App\Modules\Badges\Enums\Badge;
use App\Modules\Badges\Services\EarnedBadges;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** One's own badges from every practice. They stay when access to a practice has ended. */
new #[Layout('layouts::portal'), Title('My badges')] class extends Component
{
    public function render(EarnedBadges $badges): View
    {
        $earned = $badges->of(auth()->user());

        return $this->view(['earned' => $earned, 'open' => array_filter(Badge::cases(), fn (Badge $badge): bool => ! isset($earned[$badge->value]))]);
    }
};
?>

@php
    $total = count(Badge::cases());
    $summary = match (count($earned)) {
        0 => 'Finish your first lesson to earn your first badge.',
        $total => "Outstanding! You have earned all {$total} badges.",
        default => 'Good work! You have earned '.count($earned)." of {$total} badges.",
    };
@endphp

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My badges" :description="$summary" />

    @if ($earned !== [])
        <section data-tour="earned" class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Earned <span class="text-sm font-normal text-empower-subtle">({{ count($earned) }})</span></h2>
            <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(17rem,100%),1fr))] gap-5">
                @foreach ($earned as $value => $earnedAt)
                    <x-badge-card :badge="Badge::from($value)" :$earnedAt wire:key="badge-{{ $value }}" />
                @endforeach
            </ul>
        </section>
    @endif

    @if ($open !== [])
        <section data-tour="open" class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Still to earn <span class="text-sm font-normal text-empower-subtle">({{ count($open) }})</span></h2>
            <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(17rem,100%),1fr))] gap-5">
                @foreach ($open as $badge)
                    <x-badge-card :$badge wire:key="badge-{{ $badge->value }}" />
                @endforeach
            </ul>
        </section>
    @endif
</div>
