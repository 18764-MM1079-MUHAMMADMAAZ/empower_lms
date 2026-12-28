<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Services\CourseEntry;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Course')] class extends Component
{
    #[Locked]
    public int $enrollmentId;

    public function mount(Enrollment $enrollment): void
    {
        $this->enrollmentId = $enrollment->id;
    }

    public function render(CompanyContext $context, CourseEntry $entry): View
    {
        $company = $context->current() ?? abort(403);
        $enrollment = $entry->enrollments(auth()->user(), $company)->with('course')->findOrFail($this->enrollmentId);
        $closed = $entry->closed(auth()->user(), $company, collect([$enrollment]))[$enrollment->id] ?? null;

        return $this->view([
            'course' => $enrollment->course,
            'closed' => $closed,
            'sections' => $closed === null ? $enrollment->course->sections()->with('lessons.file')->get() : null,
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
    @else
        <x-course-outline :$sections />
    @endif
</div>
