<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Learning\Services\CourseProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/** One lesson at a time, with the way to the next. */
new #[Layout('layouts::portal'), Title('Lesson')] class extends Component
{
    #[Locked]
    public int $enrollmentId;

    #[Locked]
    public int $lessonId;

    public function mount(Enrollment $enrollment, Lesson $lesson, RecordLesson $record): void
    {
        [$this->enrollmentId, $this->lessonId] = [$enrollment->id, $lesson->id];

        try {
            $record->open(auth()->user(), $this->company(), $enrollment->id, $lesson->id);
        } catch (ValidationException) {
            // The course is closed to them; its page says why.
            $this->redirectRoute('training', $enrollment, navigate: true);
        }
    }

    public function done(RecordLesson $record, CourseProgress $progress): void
    {
        $this->resetErrorBag();
        $isFinished = $record->complete(auth()->user(), $this->company(), $this->enrollmentId, $this->lessonId);
        $outline = $progress->outline(Enrollment::query()->with('course')->findOrFail($this->enrollmentId));
        $next = $isFinished ? null : $outline->next($outline->lesson($this->lessonId));

        $this->redirect($next === null ? route('training', $this->enrollmentId) : route('training.lesson', [$this->enrollmentId, $next]), navigate: true);
    }

    /** Draws the page again, with the new progress. */
    #[On('quiz-handed-in'), On('package-finished')]
    public function refreshProgress(): void {}

    private function company(): Company
    {
        return app(CompanyContext::class)->current() ?? abort(403);
    }

    public function render(CourseEntry $entry, CourseProgress $progress): View
    {
        $company = $this->company();
        $enrollment = $entry->enrollments(auth()->user(), $company)->with('course')->findOrFail($this->enrollmentId);
        $closed = $entry->closed(auth()->user(), $company, collect([$enrollment]))[$enrollment->id] ?? null;
        $outline = $closed === null ? $progress->outline($enrollment) : null;

        return $this->view([
            'enrollment' => $enrollment,
            'closed' => $closed,
            'outline' => $outline,
            'lesson' => $lesson = $outline === null ? null : ($outline->lesson($this->lessonId) ?? abort(404)),
            'isLocked' => $lesson !== null && $outline->isLocked($lesson),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    @if ($closed !== null)
        <x-ui.alert tone="warning" title="You cannot open this course right now">{{ $closed }}</x-ui.alert>
    @else
        <x-ui.page-header :title="$lesson->title" :description="$enrollment->course->title">
            <x-slot:actions><x-ui.button variant="secondary" :href="route('training', $enrollment)" wire:navigate>Course overview</x-ui.button></x-slot:actions>
        </x-ui.page-header>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="flex min-w-0 flex-col gap-4">
                @error('lesson')
                    <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
                @enderror

                <x-ui.card data-tour="lesson">
                    @if ($isLocked)
                        <p class="text-sm">Finish the lessons before this one first.</p>
                    @elseif ($lesson->type === LessonType::Quiz)
                        <livewire:take-quiz :enrollment-id="$enrollment->id" :lesson-id="$lesson->id" wire:key="quiz-{{ $lesson->id }}" />
                    @elseif ($lesson->type === LessonType::Scorm)
                        <livewire:play-package :enrollment-id="$enrollment->id" :lesson-id="$lesson->id" wire:key="package-{{ $lesson->id }}" />
                    @else
                        <x-lesson-content :$lesson />
                        @if ($lesson->type === LessonType::Session)<livewire:choose-session :enrollment-id="$enrollment->id" :lesson-id="$lesson->id" wire:key="session-{{ $lesson->id }}" />@endif
                    @endif
                </x-ui.card>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        @if ($previous = $outline->previous($lesson))
                            <x-ui.button variant="secondary" :href="route('training.lesson', [$enrollment, $previous])" wire:navigate>Previous lesson</x-ui.button>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($outline->isDone($lesson))
                            <x-ui.badge tone="success">Done</x-ui.badge>
                        @elseif ($lesson->type->isFinishedByLearner() && ! $isLocked)
                            <x-ui.button wire:click="done">Mark as done</x-ui.button>
                        @endif
                        @if (($next = $outline->next($lesson)) && ! $outline->isLocked($next))
                            <x-ui.button :variant="$outline->isDone($lesson) ? 'primary' : 'ghost'" :href="route('training.lesson', [$enrollment, $next])" wire:navigate>Next lesson</x-ui.button>
                        @elseif ($next === null && $outline->isDone($lesson))
                            <x-ui.button :href="route('training', $enrollment)" wire:navigate>Back to the course</x-ui.button>
                        @endif
                    </div>
                </div>
            </div>

            <x-ui.card data-tour="lessons" title="Lessons">
                <x-ui.progress :progress="$outline->progress()" label="Progress of this course" />
                <x-course-steps :$outline :current="$lesson" />
            </x-ui.card>
        </div>
    @endif
</div>
