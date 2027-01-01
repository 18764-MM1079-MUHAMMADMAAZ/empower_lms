<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** A course of the practice, or a global one it can use, as learners will see it. */
new #[Layout('layouts::portal'), Title('Course preview')] class extends Component
{
    #[Locked]
    public int $courseId;

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
    }

    public function render(CompanyContext $context, CourseAccess $access): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageCourses', $company);

        // Only within the open practice, even for someone who manages several.
        $course = Course::query()->where(fn (Builder $either) => $either->where('owner_company_id', $company->id)->orWhereNull('owner_company_id'))->findOrFail($this->courseId);
        abort_unless($access->canPreview(auth()->user(), $course, $company), 404);

        return $this->view(['course' => $course, 'sections' => $course->sections()->with(['lessons.file', 'lessons.quiz.questions'])->get()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$course->title" :description="$course->description">
        <x-slot:picture>@if ($course->image_path !== null)<x-course-picture :$course class="w-full" />@endif</x-slot:picture>
        <x-slot:actions><x-ui.button variant="secondary" :href="$course->isGlobal() ? route('company.courses') : route('company.course', $course)" wire:navigate>Back</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <x-ui.alert>This is a preview. Nothing you do here is recorded as training.</x-ui.alert>
    {{-- People who only use a global course may have to take its quizzes themselves. --}}
    <x-course-outline :$sections :show-answers="! $course->isGlobal()" />
</div>
