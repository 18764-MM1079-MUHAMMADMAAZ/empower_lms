<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\TrainingSessions\Actions\BookSession;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Models\SessionBooking;
use App\Modules\TrainingSessions\Models\TrainingSession;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The dates of one lesson for the learner, who takes a place in one of them. */
new class extends Component
{
    #[Locked]
    public int $enrollmentId;

    #[Locked]
    public int $lessonId;

    public function join(int $sessionId, BookSession $book): void
    {
        $this->resetErrorBag();
        $book->join(auth()->user(), $this->company(), $this->enrollmentId, $sessionId);
    }

    public function leave(int $sessionId, BookSession $book): void
    {
        $this->resetErrorBag();
        $book->leave(auth()->user(), $this->company(), $this->enrollmentId, $sessionId);
    }

    private function company(): Company
    {
        return app(CompanyContext::class)->current() ?? abort(403);
    }

    public function render(CourseEntry $entry): View
    {
        $company = $this->company();
        $enrollment = $entry->enrollments(auth()->user(), $company)->findOrFail($this->enrollmentId);
        abort_if(isset($entry->closed(auth()->user(), $company, collect([$enrollment]))[$enrollment->id]), 404);
        $mine = SessionBooking::query()->with('session')->where('enrollment_id', $enrollment->id)->whereRelation('session', 'lesson_id', $this->lessonId)->get();

        return $this->view([
            'attended' => $mine->firstWhere('state', BookingState::Attended),
            // Until someone notes who came. A later date goes before one that is over.
            'booked' => $mine->sortByDesc('session.starts_at')->first(fn (SessionBooking $booking): bool => $booking->state === BookingState::Booked && $booking->session->cancelled_at === null),
            'isOpen' => $enrollment->status->isOpen(),
            'sessions' => TrainingSession::query()->openTo($company->id)->upcoming()->where('course_id', $enrollment->course_id)->where('lesson_id', $this->lessonId)->withCount('bookings')->orderBy('starts_at')->orderBy('id')->get(),
        ]);
    }
};
?>

<div class="flex flex-col gap-4">
    @error('lesson')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror

    @if ($attended !== null)
        <x-ui.alert tone="success" title="You took part">{{ $attended->session->when() }}, {{ $attended->session->location() }}.</x-ui.alert>
    @elseif ($booked !== null)
        @php($isOver = $booked->session->ends_at->isPast())
        <x-ui.alert tone="info" :title="$isOver ? 'This session is over' : 'You have a place'">
            <p>{{ $booked->session->when() }}@if ($booked->session->place !== null), {{ $booked->session->place }}@endif</p>
            @if ($booked->session->trainer !== null)<p>With {{ $booked->session->trainer }}</p>@endif
            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if ($booked->session->join_url !== null && ! $isOver)<x-ui.button :href="$booked->session->join_url" target="_blank" rel="noopener noreferrer">Join online</x-ui.button>@endif
                @if (! $booked->session->hasStarted())<x-ui.button variant="secondary" wire:click="leave({{ $booked->training_session_id }})" wire:confirm="Give your place back? Someone else can take it then.">Give the place back</x-ui.button>@endif
            </div>
            @if ($booked->session->hasStarted())<p class="mt-1 text-xs text-empower-subtle">The lesson is finished once your trainer has noted that you came. If you could not come, choose another date.</p>@endif
        </x-ui.alert>
    @endif

    @if ($attended === null && $isOpen)
        <section class="flex flex-col gap-2">
            <h2 class="text-base font-semibold text-navy">{{ $booked === null ? 'Choose a date' : 'Other dates' }}</h2>
            @php($others = $sessions->where('id', '!=', $booked?->training_session_id))
            @if ($others->isEmpty())
                <p class="text-sm text-empower-subtle">{{ $booked === null ? 'There is no date yet. When your practice sets one, it appears here.' : 'There are no other dates now.' }}</p>
            @else
                <ul class="divide-y divide-empower-border border-y border-empower-border">
                    @foreach ($others as $session)
                        @php($free = $session->seats === null ? null : max(0, $session->seats - $session->bookings_count))
                        <li wire:key="session-{{ $session->id }}" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-3 text-sm">
                            <div class="min-w-0"><p class="font-medium">{{ $session->when() }}</p><p class="text-empower-subtle">{{ Str::ucfirst($session->location()) }}{{ $session->trainer === null ? '' : ', with '.$session->trainer }}{{ $free === null ? '' : ($free === 0 ? ', full' : trans_choice('{1}, 1 seat left|[2,*], :count seats left', $free)) }}</p></div>
                            @if ($free !== 0)<x-ui.button variant="secondary" wire:click="join({{ $session->id }})">{{ $booked === null || $booked->session->hasStarted() ? 'Take a place' : 'Change to this date' }}<span class="sr-only">, {{ $session->when() }}</span></x-ui.button>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</div>
