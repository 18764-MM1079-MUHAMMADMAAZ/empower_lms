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
        $closed = $entry->closed(auth()->user(), $company, collect([$enrollment]))[$enrollment->id] ?? null;

        return $this->view([
            'enrollment' => $enrollment,
            'course' => $enrollment->course,
            'closed' => $closed,
            'outline' => $closed === null ? $progress->outline($enrollment) : null,
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$course->title" :description="$course->description">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('dashboard')" wire:navigate>My training</x-ui.button></x-slot:actions>
    </x-ui.page-header>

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

        <x-ui.card data-tour="progress" title="Your progress">
            <div @class(['grid items-center gap-5 sm:grid-cols-[16rem_minmax(0,1fr)]' => $course->image_path !== null])>
            @if ($course->image_path !== null)<x-course-picture :$course class="w-full" />@endif
            <div class="flex flex-col gap-4">
            <x-ui.progress :progress="$outline->progress()" label="Progress of this course" />
            <div><x-ui.button :variant="$enrollment->certificate === null ? 'primary' : 'secondary'" :href="route('training.lesson', [$enrollment, $outline->current()])" wire:navigate>{{ $enrollment->completed_at !== null ? 'Look back' : ($outline->isStarted() ? 'Continue' : 'Start') }}</x-ui.button></div>
            </div>
            </div>
        </x-ui.card>

        <x-ui.card data-tour="lessons" title="Lessons"><x-course-steps :$outline /></x-ui.card>
    @endif
</div>
