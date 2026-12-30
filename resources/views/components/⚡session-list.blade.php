<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\TrainingSessions\Models\TrainingSession;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** The sessions of the open practice with those of Empower, or only those of Empower when no company is given. */
new class extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $companyId = null;

    /** "past", anything else shows what is to come. */
    public string $show = 'upcoming';

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Sessions), 404);
        $isPast = $this->show === 'past';

        return $this->view([
            'isPast' => $isPast,
            'sessions' => TrainingSession::query()->with(['course', 'lesson'])->withCount('bookings')
                ->when($this->companyId === null, fn (Builder $global) => $global->whereNull('company_id'), fn (Builder $open) => $open->openTo($this->companyId))
                // One that is going on now is still among the first: people note who comes.
                ->where('ends_at', $isPast ? '<=' : '>', now())->orderBy('starts_at', $isPast ? 'desc' : 'asc')->orderBy('id')->paginate(25),
        ]);
    }
};
?>

<div class="flex flex-col gap-4">
    <div class="flex"><x-ui.segments label="Sessions to show" property="show" :options="['upcoming' => 'To come', 'past' => 'Past']" :chosen="$isPast ? 'past' : 'upcoming'" /></div>
    @if ($sessions->isEmpty())
        <x-ui.empty-state :title="$isPast ? 'No past sessions' : 'No sessions planned'">{{ $isPast ? 'Sessions appear here when they are over.' : 'First add a lesson of the kind “Classroom or webinar” to a course. Then set its dates here.' }}</x-ui.empty-state>
    @else
        <x-ui.table caption="Sessions">
            <x-slot:head><th scope="col">When</th><th scope="col">Course and lesson</th><th scope="col">Where</th><th scope="col">People</th><th scope="col">Status</th></x-slot:head>
            @foreach ($sessions as $session)
                <tr wire:key="session-{{ $session->id }}">
                    <td class="whitespace-nowrap"><a href="{{ route($companyId === null ? 'platform.session' : 'company.session', $session) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $session->starts_at->local()->format('D, M j, Y') }}</a><span class="block text-xs text-empower-subtle">{{ $session->starts_at->local()->format('g:i A') }} to {{ $session->ends_at->local()->format('g:i A') }} ET</span></td>
                    <td>{{ $session->course->title }}<span class="block text-xs text-empower-subtle">{{ $session->lesson->title }}</span></td>
                    <td>{{ Str::ucfirst($session->location()) }}@if ($companyId !== null && $session->company_id === null)<span class="block text-xs text-empower-subtle">From Empower</span>@endif</td>
                    <td>{{ $session->bookings_count }}{{ $session->seats === null ? '' : ' of '.$session->seats }}</td>
                    <td><x-ui.badge :tone="$session->cancelled_at !== null ? 'danger' : ($isPast ? 'neutral' : 'success')">{{ $session->cancelled_at !== null ? 'Cancelled' : ($isPast ? 'Over' : ($session->hasStarted() ? 'Going on' : 'Planned')) }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $sessions->links() }}
    @endif
</div>
