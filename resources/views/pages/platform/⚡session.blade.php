<?php

use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\TrainingSessions\Models\TrainingSession;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Session')] class extends Component
{
    #[Locked]
    public int $sessionId;

    public function mount(TrainingSession $session): void
    {
        $this->sessionId = $session->id;
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Sessions), 404);

        return $this->view(['session' => TrainingSession::query()->with(['course', 'lesson'])->whereNull('company_id')->findOrFail($this->sessionId)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$session->lesson->title" :description="$session->course->title">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.sessions')" wire:navigate>All sessions</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:session-people :session-id="$session->id" />
    @if (! $session->hasStarted() && $session->cancelled_at === null)<livewire:session-form :session-id="$session->id" />@endif
</div>
