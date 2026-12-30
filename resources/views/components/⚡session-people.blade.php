<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\TrainingSessions\Actions\BookSession;
use App\Modules\TrainingSessions\Actions\ManageSession;
use App\Modules\TrainingSessions\Actions\MarkAttendance;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Models\SessionBooking;
use App\Modules\TrainingSessions\Models\TrainingSession;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One session: who has a place and who came. A practice sees only its own people, also in a session of Empower. */
new class extends Component
{
    private const int SHOWN = 50;

    /** The open practice; null for platform admins, who see a session of Empower with everyone. */
    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public int $sessionId;

    public string $search = '';

    /** @var list<string> enrollment IDs */
    public array $people = [];

    public string $notice = '';

    public function add(BookSession $book): void
    {
        $session = $this->session();
        $this->validate(['people' => ['required', 'array', 'max:200'], 'people.*' => ['integer']], ['people.required' => 'Choose at least one person.']);
        $book->add($session, $this->companyId, array_map(intval(...), $this->people), auth()->user());
        $this->notice = trans_choice('{1} 1 person has a place.|[2,*] :count people have a place.', count($this->people));
        $this->reset('people', 'search');
        $this->dispatch('close-modal', name: 'people');
    }

    public function remove(int $bookingId, BookSession $book): void
    {
        $book->remove($this->bookings($this->session())->findOrFail($bookingId), $this->companyId, auth()->user());
        $this->notice = 'The place is free again.';
    }

    public function mark(int $bookingId, bool $hasCome, MarkAttendance $mark): void
    {
        $mark->handle($this->bookings($this->session())->findOrFail($bookingId), $hasCome, auth()->user());
    }

    public function markAll(MarkAttendance $mark): void
    {
        $this->bookings($this->session())->where('state', BookingState::Booked)->orderBy('id')->get()->each(fn (SessionBooking $booking) => $mark->handle($booking, true, auth()->user()));
        $this->notice = 'Everyone else is noted as attended.';
    }

    public function cancel(ManageSession $manage): void
    {
        $manage->cancel($this->session(), auth()->user());
        $this->notice = 'The session is cancelled. Everyone who had a place gets an email.';
    }

    /** @return Builder<SessionBooking> */
    private function bookings(TrainingSession $session): Builder
    {
        return SessionBooking::query()->where('training_session_id', $session->id)->when($this->companyId !== null, fn (Builder $own) => $own->whereRelation('enrollment', 'company_id', $this->companyId));
    }

    /** Every action starts here, with the check that belongs to the scope. */
    private function session(): TrainingSession
    {
        $this->notice = '';
        $this->resetErrorBag();

        return $this->find();
    }

    private function find(): TrainingSession
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Sessions), 404);

        return TrainingSession::query()->with(['course', 'lesson'])->withCount('bookings')
            ->when($this->companyId === null, fn (Builder $global) => $global->whereNull('company_id'), fn (Builder $open) => $open->openTo($this->companyId))->findOrFail($this->sessionId);
    }

    public function render(BookSession $book): View
    {
        $session = $this->find();
        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return $this->view([
            'session' => $session,
            // Attendance in a session of Empower is noted by Empower.
            'isOwn' => $session->company_id === $this->companyId,
            'bookings' => $this->bookings($session)->with(['enrollment.member.user', 'enrollment.company'])->get()->sortBy('enrollment.member.user.name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'candidates' => $book->candidates($session, $this->companyId)->with(['member.user', 'company'])
                ->when(trim($this->search) !== '', fn (Builder $match) => $match->whereHas('member.user', fn (Builder $user) => $user->where(fn (Builder $either) => $either->where('name', 'like', $term)->orWhere('email', 'like', $term))))
                ->limit(self::SHOWN)->get()->sortBy('member.user.name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <div role="status">@if ($notice !== '')<x-ui.alert tone="success">{{ $notice }}</x-ui.alert>@endif</div>
    @foreach (['people', 'session'] as $field)@error($field)<x-ui.alert tone="danger" wire:key="error-{{ $field }}">{{ $message }}</x-ui.alert>@enderror @endforeach

    <x-ui.card data-tour="facts">
        <dl class="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="flex flex-col gap-1"><dt class="text-xs text-empower-subtle">When</dt><dd class="font-medium">{{ $session->when() }}</dd></div>
            <div class="flex flex-col gap-1"><dt class="text-xs text-empower-subtle">Where</dt><dd class="font-medium break-words">{{ $session->place ?? 'Online' }}@if ($session->join_url !== null)<a href="{{ $session->join_url }}" target="_blank" rel="noopener noreferrer" class="block text-accent-dark hover:underline">Link to join</a>@endif</dd></div>
            <div class="flex flex-col gap-1"><dt class="text-xs text-empower-subtle">Trainer</dt><dd class="font-medium">{{ $session->trainer ?? '–' }}</dd></div>
            <div class="flex flex-col gap-1"><dt class="text-xs text-empower-subtle">Seats taken</dt><dd class="font-medium">{{ $session->bookings_count }}{{ $session->seats === null ? ', no limit' : ' of '.$session->seats }}</dd></div>
        </dl>
        @if ($session->cancelled_at !== null)
            <x-ui.alert tone="danger" title="This session is cancelled">Cancelled on {{ $session->cancelled_at->local()->format('M j, Y') }}.</x-ui.alert>
        @elseif ($isOwn && ! $session->hasStarted())
            <div class="flex flex-wrap gap-2 border-t border-empower-border pt-4">
                <x-ui.button variant="secondary" x-on:click="$dispatch('open-modal', { name: 'session' })">Change</x-ui.button>
                <x-ui.button variant="ghost" wire:click="cancel" wire:confirm.danger="Cancel this session? Everyone who has a place gets an email. This cannot be undone.">Cancel session</x-ui.button>
            </div>
        @endif
    </x-ui.card>

    <section data-tour="people" class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><h2 class="text-base font-semibold text-navy">People <span class="text-sm font-normal text-empower-subtle">({{ $bookings->count() }})</span></h2>
                <p class="text-sm text-empower-subtle">{{ ! $isOwn ? 'Empower notes who came.' : ($session->hasStarted() ? 'Note who came. That finishes the lesson for them.' : 'Once the session has begun, you can note here who came.') }}</p></div>
            @if ($session->cancelled_at === null)
                <div class="flex flex-wrap gap-2">
                    @if ($isOwn && $session->hasStarted() && $bookings->contains('state', BookingState::Booked))<x-ui.button variant="secondary" wire:click="markAll" wire:confirm="Note everyone who is left as attended? This finishes the lesson for them and cannot be undone.">Everyone came</x-ui.button>@endif
                    <x-ui.button x-on:click="$dispatch('open-modal', { name: 'people' })">Add people</x-ui.button>
                </div>
            @endif
        </div>
        @if ($bookings->isEmpty())
            <x-ui.empty-state title="Nobody has a place yet">People who take the course choose a date themselves, or you add them.</x-ui.empty-state>
        @else
            <x-ui.table caption="People in this session">
                <x-slot:head><th scope="col">Person</th>@if ($companyId === null)<th scope="col">Practice</th>@endif <th scope="col" class="max-sm:hidden">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
                @foreach ($bookings as $booking)
                    @php($name = $booking->enrollment->member->user->name)
                    <tr wire:key="booking-{{ $booking->id }}">
                        <td class="font-medium">{{ $name }}<span class="block text-xs font-normal text-empower-subtle [overflow-wrap:anywhere]">{{ $booking->enrollment->member->user->email }}</span><span class="mt-1 block sm:hidden"><x-ui.badge :tone="$booking->state->tone()">{{ $booking->state->label() }}</x-ui.badge></span></td>
                        @if ($companyId === null)<td>{{ $booking->enrollment->company->name }}</td>@endif
                        <td class="max-sm:hidden"><x-ui.badge :tone="$booking->state->tone()">{{ $booking->state->label() }}</x-ui.badge></td>
                        <td>
                            <div class="flex justify-end gap-2 max-sm:flex-col">
                                @if ($session->cancelled_at === null && $session->hasStarted() && $isOwn && $booking->state !== BookingState::Attended)
                                    <x-ui.button variant="secondary" is-small wire:click="mark({{ $booking->id }}, true)">Attended<span class="sr-only">: {{ $name }}</span></x-ui.button>
                                    @if ($booking->state === BookingState::Booked)<x-ui.button variant="ghost" is-small wire:click="mark({{ $booking->id }}, false)">Did not come<span class="sr-only">: {{ $name }}</span></x-ui.button>@endif
                                @elseif ($session->cancelled_at === null && ! $session->hasStarted())
                                    <x-ui.button variant="ghost" is-small wire:click="remove({{ $booking->id }})" wire:confirm="Take {{ $name }} off the list?">Take off<span class="sr-only"> {{ $name }}</span></x-ui.button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </section>

    <x-ui.modal name="people" title="Add people" submit="add">
        <p class="text-empower-subtle">People who are enrolled in “{{ $session->course->title }}” and still need this lesson.</p>
        <x-ui.field name="search" label="Find by name or email"><x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" /></x-ui.field>
        <x-ui.error name="people" />
        @if ($candidates->isEmpty())
            <p>Nobody found.</p>
        @else
            <div class="flex max-h-64 flex-col overflow-y-auto rounded-lg border border-empower-field px-3 py-1">
                @foreach ($candidates as $candidate)
                    <label class="flex items-center gap-3 py-1.5" wire:key="candidate-{{ $candidate->id }}">
                        <input type="checkbox" value="{{ $candidate->id }}" wire:model="people" class="size-4 shrink-0 accent-navy">
                        <span class="min-w-0 break-words">{{ $candidate->member->user->name }} <span class="block text-xs text-empower-subtle">{{ $companyId === null ? $candidate->company->name : $candidate->member->user->email }}</span></span>
                    </label>
                @endforeach
            </div>
            @if ($candidates->count() === 50)<p class="text-xs text-empower-subtle">The first 50. Search to find others.</p>@endif
        @endif
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'people' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Add to the session</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
