<?php

use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Actions\ChangePrerequisites;
use App\Modules\Courses\Actions\ManageCourse;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Services\CourseAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Edits a course of the open practice, or a global one when no company is given. */
new class extends Component
{
    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public int $courseId;

    public string $title = '';

    public string $description = '';

    public string $category = '';

    public bool $inOrder = false;

    public bool $givesCertificate = true;

    public string $design = '';

    public string $required = '';

    public string $notice = '';

    public function mount(): void
    {
        $course = $this->course();
        $this->title = $course->title;
        $this->description = (string) $course->description;
        $this->category = (string) $course->category_id;
        $this->inOrder = $course->lessons_in_order;
        $this->givesCertificate = $course->gives_certificate;
        $this->design = (string) $course->certificate_design_id;
    }

    public function save(ManageCourse $manage): void
    {
        $course = $this->course();
        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['nullable', Rule::exists('course_categories', 'id')],
        ]);
        $manage->update($course, $this->title, $this->description, $this->category === '' ? null : (int) $this->category, auth()->user(), $this->inOrder, $this->givesCertificate, $this->design === '' ? null : (int) $this->design);
        $this->notice = 'Saved.';
    }

    public function publish(ManageCourse $manage): void
    {
        $this->resetErrorBag();
        $manage->changeStatus($this->course(), CourseStatus::Published, auth()->user());
        $this->notice = 'The course is published.';
    }

    public function archive(ManageCourse $manage): void
    {
        $this->resetErrorBag();
        $manage->changeStatus($this->course(), CourseStatus::Archived, auth()->user());
        $this->notice = 'The course is archived.';
    }

    public function addRequired(ChangePrerequisites $prerequisites): void
    {
        $this->resetErrorBag();
        $course = $this->course();
        $required = $this->candidates($course)->find((int) $this->required);

        if ($required === null) {
            $this->addError('required', 'Choose a course.');

            return;
        }

        $prerequisites->add($course, $required, auth()->user());
        $this->reset('required');
    }

    public function removeRequired(int $courseId, ChangePrerequisites $prerequisites): void
    {
        $this->resetErrorBag();
        $prerequisites->remove($this->course(), $courseId, auth()->user());
    }

    /** Every action starts here, with the check that belongs to the scope. */
    private function course(): Course
    {
        $this->notice = '';

        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId), 404);

        return Course::query()->with('owner')->where('owner_company_id', $this->companyId)->findOrFail($this->courseId);
    }

    /** @return Builder<Course> courses that this one could require */
    private function candidates(Course $course): Builder
    {
        return Course::query()
            ->where(fn (Builder $either) => $either
                ->where(fn (Builder $own) => $own->where('owner_company_id', $course->owner_company_id)->where('status', '!=', CourseStatus::Archived))
                ->when($course->owner !== null, fn (Builder $query) => $query->orWhere(fn (Builder $open) => $open->availableTo($course->owner))))
            ->whereKeyNot($course->id)
            ->whereNotIn('id', $course->prerequisites()->select('courses.id'))
            ->orderBy('title');
    }

    public function render(): View
    {
        $notice = $this->notice;
        $course = $this->course();
        $this->notice = $notice;

        return $this->view([
            'course' => $course,
            'categories' => CourseCategory::query()->orderBy('name')->get(),
            'designs' => CertificateDesign::query()->where(fn (Builder $either) => $either->whereNull('archived_at')->orWhere('id', $course->certificate_design_id))->orderBy('name')->get(),
            'prerequisites' => $course->prerequisites()->orderBy('title')->get(),
            'candidates' => $this->candidates($course)->get(['id', 'title', 'owner_company_id']),
        ]);
    }
};
?>

<div data-tour="details" class="flex flex-col gap-6">
    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @error('status')
        <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
    @enderror

    <x-ui.card title="Course">
        <x-slot:actions><x-ui.badge :tone="$course->status->tone()">{{ $course->status->label() }}</x-ui.badge></x-slot:actions>

        <form wire:submit="save" class="flex flex-col gap-4">
            <x-ui.field name="title" label="Title" required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
            <x-ui.field name="description" label="Description" hint="What people learn in this course."><x-ui.textarea name="description" rows="4" maxlength="5000" wire:model="description" /></x-ui.field>
            <x-ui.field name="category" label="Category" class="max-w-sm">
                <x-ui.select name="category" wire:model="category">
                    <option value="">No category</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="inOrder" class="size-4 accent-navy"> Lessons must be done in their order</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="givesCertificate" class="size-4 accent-navy"> People get a certificate when they finish</label>
            @if ($designs->isNotEmpty())
                <x-ui.field name="design" label="Certificate design" hint="For certificates from now on. Those already issued keep their look." class="max-w-sm">
                    <x-ui.select name="design" wire:model="design">
                        <option value="">Standard</option>
                        @foreach ($designs as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}{{ $option->archived_at === null ? '' : ' (archived, gives the standard one)' }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            @endif
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="submit">Save</x-ui.button>
                @if ($course->status === CourseStatus::Published)
                    <x-ui.button variant="secondary" wire:click="archive" wire:confirm="Archive this course? It can no longer be assigned. Training records are kept.">Archive</x-ui.button>
                @else
                    <x-ui.button variant="secondary" wire:click="publish">Publish</x-ui.button>
                @endif
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="To finish first">
        <p class="text-sm text-empower-subtle">People can start this course after they have finished these. A course that a practice cannot use is not asked of its people.</p>

        @if ($prerequisites->isNotEmpty())
            <ul class="flex flex-col divide-y divide-empower-border text-sm">
                @foreach ($prerequisites as $needed)
                    <li class="flex items-center justify-between gap-4 py-2" wire:key="required-{{ $needed->id }}">
                        <span>{{ $needed->title }} @if ($needed->status !== CourseStatus::Published)<x-ui.badge :tone="$needed->status->tone()">{{ $needed->status->label() }}</x-ui.badge>@endif</span>
                        <x-ui.button variant="ghost" wire:click="removeRequired({{ $needed->id }})">Remove<span class="sr-only"> {{ $needed->title }}</span></x-ui.button>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($candidates->isNotEmpty())
            <form wire:submit="addRequired" class="flex max-w-lg flex-col gap-4">
                <x-ui.field name="required" label="Add a course">
                    <x-ui.select name="required" wire:model="required">
                        <option value="">Choose a course</option>
                        @foreach ($candidates as $candidate)
                            <option value="{{ $candidate->id }}">{{ $candidate->title }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <div><x-ui.button type="submit" variant="secondary">Add</x-ui.button></div>
            </form>
        @endif
    </x-ui.card>
</div>
