<?php

use App\Modules\Companies\Enums\Portal;
use App\Modules\Tours\Services\TourGuide;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The button "Take a tour". resources/js/tour.js reads the steps from it and says when the tour has ended. */
new class extends Component
{
    #[Locked]
    public string $route = '';

    public function finish(TourGuide $guide): void
    {
        $guide->markSeen(auth()->user(), Portal::ofRoute($this->route));
    }

    public function render(TourGuide $guide): View
    {
        return $this->view([
            'steps' => $guide->steps($this->route),
            'isSeen' => $guide->isSeen(auth()->user(), Portal::ofRoute($this->route)),
            'opensByItself' => $guide->opensByItself(auth()->user(), $this->route),
        ]);
    }
};
?>

<div data-tour="tour">
    <button type="button" data-tour-steps="{{ json_encode($steps) }}" @if ($opensByItself) data-tour-auto @endif x-on:tour-ended="$wire.finish()" aria-label="Take a tour of this page"
        @class(['inline-flex size-11 items-center justify-center gap-1.5 rounded-lg border bg-white text-xs font-bold whitespace-nowrap text-navy transition-colors hover:bg-page md:w-auto md:px-3', 'border-empower-border' => $isSeen, 'tour-attention border-accent' => ! $isSeen])>
        <svg class="size-4 text-accent-dark" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
        <span class="hidden md:inline">Take a tour</span>
    </button>
</div>
