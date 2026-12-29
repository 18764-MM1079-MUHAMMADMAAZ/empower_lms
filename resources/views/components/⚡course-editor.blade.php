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
use Livewire\Attributes\On;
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

    /** Beside the button that was used: under the details, or in the panel for publishing. */
    public string $notice = '';

    public string $statusNotice = '';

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
        $this->dispatch('course-saved');
    }

    public function publish(ManageCourse $manage): void
    {
        $this->resetErrorBag();
        // What was typed but not saved yet belongs to what is published.
        $this->save($manage);
        $manage->changeStatus($this->course(), CourseStatus::Published, auth()->user());
        $this->statusNotice = 'The course is published.';
    }

    public function archive(ManageCourse $manage): void
    {
        $this->resetErrorBag();
        $manage->changeStatus($this->course(), CourseStatus::Archived, auth()->user());
        $this->statusNotice = 'The course is archived.';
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

    /** Lessons or practices changed beside this form: only the checklist has to be drawn again. */
    #[On('course-changed')]
    public function refreshChecklist(): void {}

    /** Every action starts here, with the check that belongs to the scope. */
    private function course(): Course
    {
        [$this->notice, $this->statusNotice] = ['', ''];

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
        $notices = [$this->notice, $this->statusNotice];
        $course = $this->course();
        [$this->notice, $this->statusNotice] = $notices;

        return $this->view([
            'course' => $course,
            'categories' => CourseCategory::query()->orderBy('name')->get(),
            'designs' => CertificateDesign::query()->where(fn (Builder $either) => $either->whereNull('archived_at')->orWhere('id', $course->certificate_design_id))->orderBy('name')->get(),
            'prerequisites' => $course->prerequisites()->orderBy('title')->get(),
            'candidates' => $this->candidates($course)->get(['id', 'title', 'owner_company_id']),
            'lessonCount' => $course->lessons()->count(),
            'offeredTo' => $course->isGlobal() && ! $course->is_available_by_default ? $course->companySettings()->where('is_available', true)->count() : null,
        ]);
    }
};
?>

{{-- Two parts in the columns of the page around it: the details on the left, and publishing on the right, which stays in view. --}}
<div class="contents">
    <x-ui.card id="details" data-tour="details" title="Details" class="scroll-mt-22">
        <form wire:submit="save" class="flex flex-col gap-5">
            <x-ui.field name="title" label="Title" required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
            <x-ui.field name="description" label="Description" hint="What people learn in this course. They see it before they start."><x-ui.textarea name="description" rows="4" maxlength="5000" wire:model="description" /></x-ui.field>
            <x-ui.field name="category" label="Category" class="max-w-sm">
                <x-ui.select name="category" wire:model="category">
                    <option value="">No category</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <div class="grid gap-x-8 gap-y-5 border-t border-empower-border pt-5 md:grid-cols-2">
                <x-ui.choice wire:model="inOrder" title="Lessons must be done in their order" text="The next lesson opens when the one before is done." />
                <div class="flex flex-col gap-4">
                    <x-ui.choice wire:model="givesCertificate" title="People get a certificate when they finish" text="They can download it as a PDF." />
                    @if ($designs->isNotEmpty())
                        <div x-show="$wire.givesCertificate" class="pl-7">
                            <x-ui.field name="design" label="Certificate design" hint="For certificates from now on. Those already issued keep their look.">
                                <x-ui.select name="design" wire:model="design">
                                    <option value="">Standard</option>
                                    @foreach ($designs as $option)
                                        <option value="{{ $option->id }}">{{ $option->name }}{{ $option->archived_at === null ? '' : ' (archived, gives the standard one)' }}</option>
                                    @endforeach
                                </x-ui.select>
                            </x-ui.field>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <x-ui.button type="submit">Save details</x-ui.button>
                <span wire:dirty wire:target="title, description, category, inOrder, givesCertificate, design"><x-ui.badge tone="warning">Not saved yet</x-ui.badge></span>
                <span role="status" wire:dirty.remove wire:target="title, description, category, inOrder, givesCertificate, design">@if ($notice !== '')<x-ui.badge tone="success">{{ $notice }}</x-ui.badge>@endif</span>
            </div>
        </form>
    </x-ui.card>

    <div class="flex flex-col gap-6 max-xl:order-last xl:sticky xl:top-22 xl:col-start-2 xl:row-span-3 xl:row-start-1">
        <x-ui.card data-tour="publish" title="Publish">
            <x-slot:actions><x-ui.badge :tone="$course->status->tone()">{{ $course->status->label() }}</x-ui.badge></x-slot:actions>

            <p class="text-sm">{{ match ($course->status) {
                CourseStatus::Draft => 'Only admins see this course. Publish it when it is ready.',
                CourseStatus::Published => 'People can be enrolled in this course. Changes to its lessons show at once.',
                CourseStatus::Archived => 'Nobody can be enrolled in this course any more. Training records are kept.',
            } }}</p>

            <ul class="flex flex-col divide-y divide-empower-border border-y border-empower-border text-sm">
                @foreach (array_filter([
                    ['#details', 'Description', filled($course->description), 'Written', 'Not written yet'],
                    ['#content-lessons', 'Lessons', $lessonCount > 0, $lessonCount.' '.Str::plural('lesson', $lessonCount), 'Needs at least one'],
                    $course->isGlobal() ? ['#offer', 'Who can use it', $offeredTo !== 0, $offeredTo === null ? 'Every practice' : $offeredTo.' '.Str::plural('practice', $offeredTo), 'No practice yet'] : null,
                ]) as [$target, $name, $isDone, $yes, $no])
                    <li>
                        <a href="{{ $target }}" class="group flex min-h-10 items-center gap-3 py-1.5">
                            @if ($isDone)
                                <svg class="size-5 shrink-0 text-success" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8 12.500l2.700 2.700L16 9.500" /></svg>
                            @else
                                <svg class="size-5 shrink-0 text-empower-field" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9" /></svg>
                            @endif
                            <span class="grow font-medium text-accent-dark group-hover:underline">{{ $name }}</span>
                            <span class="text-right text-xs text-empower-subtle">{{ $isDone ? $yes : $no }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>

            @error('status')
                <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
            @enderror
            @if ($statusNotice !== '')
                <x-ui.alert tone="success">{{ $statusNotice }}</x-ui.alert>
            @endif

            <div class="grid grid-cols-2 gap-2">
                <x-ui.button variant="secondary" :href="$companyId === null ? route('platform.course.preview', $courseId) : route('company.course.preview', $courseId)" wire:navigate>Preview</x-ui.button>
                @if ($course->status === CourseStatus::Published)
                    <x-ui.button variant="secondary" wire:click="archive" wire:confirm="Archive this course? It can no longer be assigned. Training records are kept.">Archive</x-ui.button>
                @else
                    <x-ui.button wire:click="publish" :disabled="$lessonCount === 0">{{ $course->status === CourseStatus::Archived ? 'Publish again' : 'Publish' }}</x-ui.button>
                @endif
            </div>
            @if ($lessonCount === 0 && $course->status !== CourseStatus::Published)
                <p class="-mt-2 text-xs text-empower-subtle">Add a lesson first, then you can publish.</p>
            @endif
        </x-ui.card>

        <x-ui.card title="To finish first">
            <p class="text-sm text-empower-subtle">{{ $prerequisites->isEmpty() ? 'People can start this course at once.' : 'People can start this course after they have finished these.' }}</p>

            @if ($prerequisites->isNotEmpty())
                <ul class="flex flex-col divide-y divide-empower-border border-y border-empower-border text-sm">
                    @foreach ($prerequisites as $needed)
                        <li class="flex items-center justify-between gap-3 py-1.5" wire:key="required-{{ $needed->id }}">
                            <span class="min-w-0 break-words">{{ $needed->title }} @if ($needed->status !== CourseStatus::Published)<x-ui.badge :tone="$needed->status->tone()">{{ $needed->status->label() }}</x-ui.badge>@endif</span>
                            <x-ui.icon-button icon="remove" label="Remove {{ $needed->title }}" wire:click="removeRequired({{ $needed->id }})" />
                        </li>
                    @endforeach
                </ul>
                @if ($course->isGlobal())<p class="text-xs text-empower-subtle">A course that a practice cannot use is not asked of its people.</p>@endif
            @endif

            @if ($candidates->isNotEmpty())
                <form wire:submit="addRequired">
                    <x-ui.field name="required" label="Another course that comes first">
                        <div class="flex gap-2">
                            <x-ui.select name="required" wire:model="required" class="min-w-0">
                                <option value="">Choose a course</option>
                                @foreach ($candidates as $candidate)
                                    <option value="{{ $candidate->id }}">{{ $candidate->title }}</option>
                                @endforeach
                            </x-ui.select>
                            <x-ui.button type="submit" variant="secondary">Add</x-ui.button>
                        </div>
                    </x-ui.field>
                </form>
            @elseif ($prerequisites->isEmpty())
                <p class="text-xs text-empower-subtle">Once there is another course, you can ask for it here.</p>
            @endif
        </x-ui.card>
    </div>
</div>
