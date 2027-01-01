<?php

use App\Modules\Courses\Models\Course;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Course preview')] class extends Component
{
    #[Locked]
    public int $courseId;

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Courses), 404);
        $course = Course::query()->whereNull('owner_company_id')->findOrFail($this->courseId);

        return $this->view(['course' => $course, 'sections' => $course->sections()->with(['lessons.file', 'lessons.quiz.questions'])->get()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$course->title" :description="$course->description">
        <x-slot:picture>@if ($course->image_path !== null)<x-course-picture :$course class="w-full" />@endif</x-slot:picture>
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.course', $course)" wire:navigate>Back</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <x-ui.alert>This is a preview. Nothing you do here is recorded as training.</x-ui.alert>
    <x-course-outline :$sections show-answers />
</div>
