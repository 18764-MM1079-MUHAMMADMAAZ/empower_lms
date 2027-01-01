<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Learning\Services\CourseProgress;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** One course of the learner: what it is about, how far they are and all its lessons. */
new #[Layout('layouts::portal'), Title('Course')] class extends Component
{
    #[Locked]
    public int $enrollmentId;

    public function mount(Enrollment $enrollment): void
    {
        $this->enrollmentId = $enrollment->id;
    }

    public function render(CompanyContext $context, CourseEntry $entry, CourseProgress $progress): View
    {
        $company = $context->current() ?? abort(403);
        $enrollment = $entry->enrollments(auth()->user(), $company)->with(['course', 'certificate'])->findOrFail($this->enrollmentId);
        $course = $enrollment->course;
        $closed = $entry->closed(auth()->user(), $company, collect([$enrollment]))[$enrollment->id] ?? null;

        $outline = $closed === null ? $progress->outline($enrollment) : null;

        return $this->view([
            'enrollment' => $enrollment,
            'course' => $course,
            'closed' => $closed,
            'outline' => $outline,
            'facts' => array_values(array_filter([
                $outline === null || $outline->lessons->isEmpty() ? null : trans_choice('{1} 1 lesson|[2,*] :count lessons', $outline->lessons->count()),
                $course->gives_certificate ? 'With a certificate' : null,
                $enrollment->status->isOpen() && $enrollment->due_on !== null ? ($enrollment->isOverdue() ? 'Was due ' : 'Due ').$enrollment->due_on->format('M j, Y') : null,
            ])),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-course-header :$course :back-url="route('dashboard')" back-label="My training" :$facts>
        @if ($outline !== null && $outline->lessons->isNotEmpty())
            <div data-tour="progress" class="flex flex-col gap-4 border-t border-empower-border pt-5 sm:flex-row sm:items-center sm:gap-6">
                <div class="flex min-w-0 grow flex-col gap-1.5">
                    <h2 class="text-sm font-medium">Your progress</h2>
                    <x-ui.progress :progress="$outline->progress()" label="Progress of this course" />
                </div>
                <div class="shrink-0"><x-ui.button :variant="$enrollment->certificate === null ? 'primary' : 'secondary'" :href="route('training.lesson', [$enrollment, $outline->current()])" wire:navigate>{{ $enrollment->completed_at !== null ? 'Look back' : ($outline->isStarted() ? 'Continue' : 'Start') }}</x-ui.button></div>
            </div>
        @endif
    </x-course-header>

    @if ($closed !== null)
        <x-ui.alert tone="warning" title="You cannot open this course right now">{{ $closed }}</x-ui.alert>
    @elseif ($outline->lessons->isEmpty())
        <x-ui.empty-state title="No lessons yet">This course has no content.</x-ui.empty-state>
    @else
        @if ($enrollment->completed_at !== null)
            <x-ui.alert tone="success" title="You finished this course">Finished on {{ $enrollment->completed_at->local()->format('M j, Y') }}. {{ $enrollment->expires_on === null ? '' : ($enrollment->isExpired() ? 'It was valid until ' : 'It is valid until ').$enrollment->expires_on->format('M j, Y').'.' }} You can look back at the lessons at any time.</x-ui.alert>
            @if ($enrollment->certificate !== null)
                <div><x-ui.button :href="route('certificate.download', $enrollment->certificate)">Download your certificate</x-ui.button></div>
            @endif
        @endif

        @if ($enrollment->completed_at !== null)<livewire:give-feedback :enrollment-id="$enrollment->id" />@endif

        <x-ui.card data-tour="lessons" title="Lessons"><x-course-steps :$outline /></x-ui.card>
    @endif
</div>
