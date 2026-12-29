<?php

use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Actions\ChangeDueDate;
use App\Modules\Enrollments\Actions\ChangeEnrollment;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Services\CourseProgress;
use App\Modules\Quizzes\Actions\AllowExtraAttempt;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use App\Modules\Quizzes\Services\AttemptLimit;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Everything one person of the open practice was ever enrolled in. */
new class extends Component
{
    #[Locked]
    public int $memberId;

    public function pause(int $enrollmentId, ChangeEnrollment $change): void
    {
        $change->handle($this->enrollment($enrollmentId), EnrollmentStatus::Suspended, auth()->user());
    }

    public function resume(int $enrollmentId, ChangeEnrollment $change): void
    {
        $change->handle($this->enrollment($enrollmentId), EnrollmentStatus::Active, auth()->user());
    }

    public function withdraw(int $enrollmentId, ChangeEnrollment $change): void
    {
        $change->handle($this->enrollment($enrollmentId), EnrollmentStatus::Withdrawn, auth()->user());
    }

    /** The enrollment whose due date is open in the dialog. */
    #[Locked]
    public ?int $dueFor = null;

    public string $dueOn = '';

    public function editDue(int $enrollmentId): void
    {
        $enrollment = $this->enrollment($enrollmentId);
        [$this->dueFor, $this->dueOn] = [$enrollment->id, (string) $enrollment->due_on?->toDateString()];
        $this->dispatch('open-modal', name: 'due-date');
    }

    public function saveDue(ChangeDueDate $change): void
    {
        $enrollment = $this->enrollment($this->dueFor ?? abort(404));
        $this->validate(['dueOn' => ['nullable', 'date_format:Y-m-d']], ['dueOn.*' => 'Enter a date.']);
        $change->handle($enrollment, $this->dueOn ?: null, auth()->user());
        $this->dispatch('close-modal', name: 'due-date');
    }

    public function allowAttempt(int $enrollmentId, int $quizId, AllowExtraAttempt $allow): void
    {
        $allow->handle($this->enrollment($enrollmentId), Quiz::query()->with('lesson')->findOrFail($quizId), auth()->user());
    }

    /**
     * What this person did in quizzes, by enrollment.
     *
     * @param  \Illuminate\Support\Collection<int, Enrollment>  $enrollments
     * @return array<int, list<array{quiz: Quiz, attempts: int, best: int, isPassed: bool, isStuck: bool, leaves: int, away: int, isEnded: bool}>>
     */
    private function quizzes(\Illuminate\Support\Collection $enrollments): array
    {
        return QuizAttempt::query()->with('quiz.lesson')->whereIn('enrollment_id', $enrollments->pluck('id'))->whereNotNull('submitted_at')
            ->select(['id', 'enrollment_id', 'quiz_id', 'score_percent', 'passed', 'ended_by_leaving'])->with('leaves')->get()
            ->groupBy('enrollment_id')->map(fn ($mine, int $enrollmentId): array => $mine->groupBy('quiz_id')->map(fn ($attempts): array => [
                'quiz' => $attempts->first()->quiz,
                'attempts' => $attempts->count(),
                'best' => (int) $attempts->max('score_percent'),
                'isPassed' => $isPassed = $attempts->contains('passed', true),
                'leaves' => $attempts->sum(fn (QuizAttempt $attempt): int => $attempt->leaves->count()),
                'away' => (int) $attempts->sum(fn (QuizAttempt $attempt): float => $attempt->leaves->sum(fn ($leave): float => $leave->left_at->diffInSeconds($leave->returned_at))),
                'isEnded' => $attempts->contains('ended_by_leaving', true),
                'isStuck' => ! $isPassed && app(AttemptLimit::class)->left($attempts->first()->quiz, $enrollmentId) === 0,
            ])->values()->all())->all();
    }

    private function enrollment(int $enrollmentId): Enrollment
    {
        $this->resetErrorBag();

        return Enrollment::query()->where('company_member_id', $this->member()->id)->findOrFail($enrollmentId);
    }

    /** Only within the open practice, even for someone who manages several. */
    private function member(): CompanyMember
    {
        $company = app(CompanyContext::class)->current() ?? abort(403);
        $member = $company->members()->findOrFail($this->memberId);
        $this->authorize('view', $member);

        return $member;
    }

    public function render(CourseProgress $progress): View
    {
        $member = $this->member();
        $enrollments = Enrollment::query()->with(['course', 'certificate'])->where('company_member_id', $member->id)->latest('enrolled_at')->latest('id')->get();

        return $this->view([
            'member' => $member,
            'canManage' => auth()->user()->can('manageEnrollments', $member->company),
            'enrollments' => $enrollments,
            'progress' => $progress->for($enrollments),
            'quizzes' => $this->quizzes($enrollments),
        ]);
    }
};
?>

<section data-tour="training" class="flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-semibold text-navy">Training</h2>
        @if ($canManage && $member->isActive())
            <x-ui.button variant="secondary" :href="route('company.enrollments', ['person' => $member->id])" wire:navigate>Enroll in courses</x-ui.button>
        @endif
    </div>

    @error('enrollment')
        <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
    @enderror

    @if ($enrollments->isEmpty())
        <x-ui.empty-state title="No courses yet">This person has not been enrolled in a course.</x-ui.empty-state>
    @else
        <x-ui.table caption="Training">
            <x-slot:head><th scope="col">Course</th><th scope="col">Enrolled</th><th scope="col">Due</th><th scope="col">Progress</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($enrollments as $enrollment)
                <tr wire:key="enrollment-{{ $enrollment->id }}">
                    <td>{{ $enrollment->course->title }}@if ($enrollment->cycle > 1)<span class="block text-xs text-empower-subtle">Time {{ $enrollment->cycle }}</span>@endif
                        @foreach ($quizzes[$enrollment->id] ?? [] as $result)
                            <span class="block text-xs text-empower-subtle">{{ $result['quiz']->lesson->title }}: {{ $result['isPassed'] ? 'passed' : 'not passed' }}, best {{ $result['best'] }}%, {{ trans_choice('{1} 1 attempt|[2,*] :count attempts', $result['attempts']) }}</span>
                            @if ($result['leaves'] > 0)
                                <span class="block text-xs font-medium text-empower-text">Left the quiz {{ trans_choice('{1} once|[2,*] :count times', $result['leaves']) }}{{ $result['away'] > 0 ? ', away for '.\Carbon\CarbonInterval::seconds($result['away'])->cascade()->forHumans(['short' => true, 'parts' => 2]) : '' }}@if ($result['isEnded']). It was handed in because of that.@endif</span>
                            @endif
                            @if ($canManage && $result['isStuck'] && $enrollment->status->isOpen() && $member->user_id !== auth()->id())
                                <x-ui.button variant="ghost" wire:click="allowAttempt({{ $enrollment->id }}, {{ $result['quiz']->id }})">Allow another attempt<span class="sr-only"> at {{ $result['quiz']->lesson->title }}</span></x-ui.button>
                            @endif
                        @endforeach
                    </td>
                    <td class="whitespace-nowrap">{{ $enrollment->enrolled_at->local()->format('M j, Y') }}@if ($enrollment->assignment_source === AssignmentSource::Rule)<span class="block text-xs text-empower-subtle">By a rule</span>@elseif ($enrollment->assignment_source === AssignmentSource::Renewal)<span class="block text-xs text-empower-subtle">To repeat it</span>@endif</td>
                    <td class="whitespace-nowrap">
                        @if ($enrollment->status->isOpen())
                            {{ $enrollment->due_on?->format('M j, Y') ?? '–' }}
                            @if ($enrollment->isOverdue())<div><x-ui.badge tone="danger">Late</x-ui.badge></div>@endif
                            @if ($canManage)<button type="button" wire:click="editDue({{ $enrollment->id }})" class="block cursor-pointer text-xs text-accent-dark underline">{{ $enrollment->due_on === null ? 'Set' : 'Change' }}<span class="sr-only"> the due date of {{ $enrollment->course->title }}</span></button>@endif
                        @else
                            –
                        @endif
                    </td>
                    <td><x-ui.progress :progress="$progress[$enrollment->id]" :label="'Progress in '.$enrollment->course->title" class="w-32" />@if ($enrollment->completed_at !== null)<span class="block text-xs text-empower-subtle">Finished {{ $enrollment->completed_at->local()->format('M j, Y') }}{{ $enrollment->expires_on === null ? '' : ($enrollment->isExpired() ? ', ended ' : ', valid until ').$enrollment->expires_on->format('M j, Y') }}</span>@endif
                        @if ($enrollment->certificate !== null)<a href="{{ route('certificate.download', $enrollment->certificate) }}" class="text-xs text-accent-dark underline">Certificate<span class="sr-only"> for {{ $enrollment->course->title }}</span></a>@endif</td>
                    <td><x-ui.badge :tone="$enrollment->status->tone()">{{ $enrollment->status->label() }}</x-ui.badge></td>
                    <td>
                        @if ($canManage && $enrollment->status->isOpen())
                            <div class="flex flex-wrap justify-end">
                                @if ($enrollment->status === EnrollmentStatus::Active)
                                    <x-ui.button variant="ghost" wire:click="pause({{ $enrollment->id }})">Pause<span class="sr-only"> {{ $enrollment->course->title }}</span></x-ui.button>
                                @else
                                    <x-ui.button variant="ghost" wire:click="resume({{ $enrollment->id }})">Resume<span class="sr-only"> {{ $enrollment->course->title }}</span></x-ui.button>
                                @endif
                                @if ($member->user_id !== auth()->id())
                                    <x-ui.button variant="ghost" wire:click="withdraw({{ $enrollment->id }})" wire:confirm.danger="Withdraw this person from {{ $enrollment->course->title }}? The record is kept.">Withdraw<span class="sr-only"> from {{ $enrollment->course->title }}</span></x-ui.button>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if ($canManage)
        <x-ui.modal name="due-date" title="Due date" submit="saveDue">
            <x-ui.field name="dueOn" label="Finish by" hint="Empty: no due date. They are reminded a week before, on the day before, and when they are late."><x-ui.input name="dueOn" type="date" wire:model="dueOn" /></x-ui.field>
            <x-slot:actions>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'due-date' })">Cancel</x-ui.button>
                <x-ui.button type="submit">Save due date</x-ui.button>
            </x-slot:actions>
        </x-ui.modal>
    @endif
</section>
