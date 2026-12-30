<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\TrainingSessions\Actions\ManageSession;
use App\Modules\TrainingSessions\Models\TrainingSession;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The dialog for a new session, or for changing one. Without a company it is a session of Empower. */
new class extends Component
{
    use TrimsInput;

    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public ?int $sessionId = null;

    public string $lesson = '';

    public string $day = '';

    public string $from = '';

    public string $until = '';

    public string $place = '';

    public string $link = '';

    public string $trainer = '';

    public string $seats = '';

    public function mount(): void
    {
        $session = $this->session();

        if ($session !== null) {
            [$this->lesson, $this->day, $this->from, $this->until] = [(string) $session->lesson_id, $session->starts_at->local()->toDateString(), $session->starts_at->local()->format('H:i'), $session->ends_at->local()->format('H:i')];
            [$this->place, $this->link, $this->trainer, $this->seats] = [(string) $session->place, (string) $session->join_url, (string) $session->trainer, (string) $session->seats];
        }
    }

    public function save(ManageSession $manage): void
    {
        $session = $this->session();
        $this->resetErrorBag();
        $this->trimInput('place', 'link', 'trainer', 'seats');
        $saved = $manage->save($session, $this->companyId, $this->only(['lesson', 'day', 'from', 'until', 'place', 'link', 'trainer', 'seats']), auth()->user());
        $this->redirectRoute($this->companyId === null ? 'platform.session' : 'company.session', $saved, navigate: true);
    }

    private function session(): ?TrainingSession
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Sessions), 404);

        return $this->sessionId === null ? null : TrainingSession::query()->where('company_id', $this->companyId)->findOrFail($this->sessionId);
    }

    public function render(ManageSession $manage): View
    {
        $session = $this->session();

        return $this->view(['lessons' => $session === null ? $manage->lessons($this->companyId)->with('course')->get()->sortBy(['course.title', 'title']) : collect()]);
    }
};
?>

<div>
    <x-ui.modal name="session" :title="$sessionId === null ? 'New session' : 'Change session'" submit="save" isWide>
        @error('session')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
        @if ($sessionId === null && $lessons->isEmpty())
            <x-ui.alert tone="warning" title="No course has such a lesson yet">Open a course, add a lesson of the kind “Classroom or webinar”, and come back to set its dates.</x-ui.alert>
        @endif
        @if ($sessionId === null)
            <x-ui.field name="lesson" label="Lesson" hint="Lessons of the kind “Classroom or webinar”." required>
                <x-ui.select name="lesson" wire:model="lesson">
                    <option value="">Choose a lesson</option>
                    @foreach ($lessons as $option)<option value="{{ $option->id }}">{{ $option->course->title }}: {{ $option->title }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
        @endif
        <div class="grid items-start gap-4 sm:grid-cols-3">
            <x-ui.field name="day" label="Day" required><x-ui.input name="day" type="date" wire:model="day" :min="App\Support\LocalTime::today()" /></x-ui.field>
            <x-ui.field name="from" label="Start" hint="US Eastern time" required><x-ui.input name="from" type="time" wire:model="from" /></x-ui.field>
            <x-ui.field name="until" label="End" required><x-ui.input name="until" type="time" wire:model="until" /></x-ui.field>
        </div>
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <x-ui.field name="place" label="Place" hint="For example: Meeting room 2. Leave empty for a webinar."><x-ui.input name="place" wire:model="place" maxlength="255" /></x-ui.field>
            <x-ui.field name="link" label="Link to join online" hint="From Teams, Zoom or another service. Only people with a place see it."><x-ui.input name="link" type="url" wire:model="link" maxlength="500" placeholder="https://" /></x-ui.field>
            <x-ui.field name="trainer" label="Trainer"><x-ui.input name="trainer" wire:model="trainer" maxlength="255" /></x-ui.field>
            <x-ui.field name="seats" label="Seats" hint="Empty: no limit"><x-ui.input name="seats" type="number" min="1" max="1000" wire:model="seats" /></x-ui.field>
        </div>
        @if ($sessionId !== null)<p class="text-xs text-empower-subtle">People who have a place get an email when the time or the place changes.</p>@endif
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'session' })">Cancel</x-ui.button>
            <x-ui.button type="submit">{{ $sessionId === null ? 'Create session' : 'Save changes' }}</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
