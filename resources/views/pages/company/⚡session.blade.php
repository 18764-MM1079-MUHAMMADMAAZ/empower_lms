<?php

use App\Modules\Companies\Services\CompanyContext;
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

    public function render(CompanyContext $context): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageCourses', $company);

        return $this->view(['company' => $company, 'session' => TrainingSession::query()->with(['course', 'lesson'])->openTo($company->id)->findOrFail($this->sessionId)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$session->lesson->title" :description="$session->course->title">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.sessions')" wire:navigate>All sessions</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:session-people :company-id="$company->id" :session-id="$session->id" />
    @if ($session->company_id === $company->id && ! $session->hasStarted() && $session->cancelled_at === null)<livewire:session-form :company-id="$company->id" :session-id="$session->id" />@endif
</div>
