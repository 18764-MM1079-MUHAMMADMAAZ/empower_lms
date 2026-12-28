<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Course')] class extends Component
{
    #[Locked]
    public int $courseId;

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
    }

    public function render(CompanyContext $context): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageCourses', $company);

        return $this->view(['course' => Course::query()->where('owner_company_id', $company->id)->findOrFail($this->courseId)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$course->title" description="A course of your practice.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.courses')" wire:navigate>All courses</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:course-editor :company-id="$course->owner_company_id" :course-id="$course->id" />
    <livewire:course-content :company-id="$course->owner_company_id" :course-id="$course->id" />
</div>
