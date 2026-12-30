<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Paths\Actions\ManagePath;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Edits a path of the open practice, or one of Empower when no company is given. */
new class extends Component
{
    use TrimsInput;

    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public int $pathId;

    public string $title = '';

    public string $description = '';

    public string $course = '';

    public string $notice = '';

    public function mount(): void
    {
        $path = $this->path();
        [$this->title, $this->description] = [$path->title, (string) $path->description];
    }

    public function save(ManagePath $manage): void
    {
        $path = $this->path();
        $this->trimInput('title', 'description');
        $this->validate(['title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000']]);
        $manage->update($path, $this->title, $this->description, auth()->user());
        $this->notice = 'Saved.';
        $this->dispatch('path-saved');
    }

    public function addCourse(ManagePath $manage): void
    {
        $manage->addCourse($this->path(), (int) $this->course, auth()->user());
        $this->reset('course');
    }

    public function removeCourse(int $courseId, ManagePath $manage): void
    {
        $manage->removeCourse($this->path(), $courseId, auth()->user());
    }

    public function moveUp(int $courseId, ManagePath $manage): void
    {
        $manage->moveUp($this->path(), $courseId, auth()->user());
    }

    public function publish(ManagePath $manage): void
    {
        $manage->changeStatus($this->path(), CourseStatus::Published, auth()->user());
    }

    public function archive(ManagePath $manage): void
    {
        $manage->changeStatus($this->path(), CourseStatus::Archived, auth()->user());
    }

    public function delete(ManagePath $manage): void
    {
        $manage->delete($this->path(), auth()->user());
        $this->redirectRoute($this->companyId === null ? 'platform.paths' : 'company.paths', navigate: true);
    }

    /** Every action starts here, with the check that belongs to the scope. */
    private function path(): LearningPath
    {
        $this->notice = '';
        $this->resetErrorBag();

        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Paths), 404);

        return LearningPath::query()->where('owner_company_id', $this->companyId)->findOrFail($this->pathId);
    }

    public function render(ManagePath $manage): View
    {
        [$notice, $errors] = [$this->notice, $this->getErrorBag()];
        $path = $this->path();
        $this->notice = $notice;
        $this->setErrorBag($errors);

        return $this->view([
            'path' => $path,
            'courses' => $path->courses()->get(),
            'candidates' => $manage->candidates($path)->orderBy('title')->orderBy('id')->get(['id', 'title']),
            'isUsed' => $path->members()->exists(),
        ]);
    }
};
?>

<div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="flex min-w-0 flex-col gap-6">
        <x-ui.card data-tour="courses" title="Courses in their order">
            <p class="text-sm text-empower-subtle">The next course opens when the one before is finished. People get all of them at once, so a due date counts for each course from the start.</p>
            @if ($courses->isEmpty())
                <x-ui.empty-state title="No courses yet">Add the first one below.</x-ui.empty-state>
            @else
                <ol class="flex flex-col divide-y divide-empower-border border-y border-empower-border text-sm">
                    @foreach ($courses as $entry)
                        <li class="flex items-center gap-3 py-2" wire:key="course-{{ $entry->id }}">
                            <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-page text-xs font-semibold text-navy" aria-hidden="true">{{ $loop->iteration }}</span>
                            <span class="min-w-0 grow font-medium break-words">{{ $entry->title }} @if ($entry->status !== CourseStatus::Published)<x-ui.badge :tone="$entry->status->tone()">{{ $entry->status->label() }}, left out</x-ui.badge>@endif</span>
                            <span class="flex shrink-0">
                                <x-ui.icon-button icon="up" label="Move {{ $entry->title }} up" wire:click="moveUp({{ $entry->id }})" :disabled="$loop->first" />
                                <x-ui.icon-button icon="remove" label="Remove {{ $entry->title }} from the path" wire:click="removeCourse({{ $entry->id }})" />
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif
            <form wire:submit="addCourse">
                <x-ui.field name="course" label="Add a course">
                    <div class="flex max-w-xl gap-2">
                        <x-ui.select name="course" wire:model="course" class="min-w-0">
                            <option value="">Choose a course</option>
                            @foreach ($candidates as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->title }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.button type="submit" variant="secondary">Add</x-ui.button>
                    </div>
                </x-ui.field>
            </form>
            @if ($isUsed)<p class="text-xs text-empower-subtle">People who are on this path do not get a new course by themselves. Enroll them in the path again to add what they miss.</p>@endif
        </x-ui.card>

        <x-ui.card title="Details">
            <form wire:submit="save" class="flex flex-col gap-5">
                <x-ui.field name="title" label="Title" required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
                <x-ui.field name="description" label="Description" hint="What it is for. People see it above their courses."><x-ui.textarea name="description" rows="3" maxlength="5000" wire:model="description" /></x-ui.field>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <x-ui.button type="submit">Save details</x-ui.button>
                    <span wire:dirty wire:target="title, description"><x-ui.badge tone="warning">Not saved yet</x-ui.badge></span>
                    <span role="status" wire:dirty.remove wire:target="title, description">@if ($notice !== '')<x-ui.badge tone="success">{{ $notice }}</x-ui.badge>@endif</span>
                </div>
            </form>
        </x-ui.card>
    </div>

    <x-ui.card data-tour="publish" title="Publish" class="xl:sticky xl:top-22">
        <x-slot:actions><x-ui.badge :tone="$path->status->tone()">{{ $path->status->label() }}</x-ui.badge></x-slot:actions>
        <p class="text-sm">{{ match ($path->status) {
            CourseStatus::Draft => 'Only admins see this path. Publish it when its courses are complete.',
            CourseStatus::Published => 'People can be enrolled in this path. A change of the order counts at once.',
            CourseStatus::Archived => 'Nobody can be enrolled in this path. People keep its courses and take them in any order.',
        } }}</p>
        @error('status')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
        <div class="flex flex-wrap gap-2">
            @if ($path->status === CourseStatus::Published)
                <x-ui.button variant="secondary" wire:click="archive" wire:confirm="Archive this path? People keep its courses, but no longer have to follow the order.">Archive</x-ui.button>
            @else
                <x-ui.button wire:click="publish" :disabled="$courses->count() < ManagePath::FEWEST_COURSES">{{ $path->status === CourseStatus::Archived ? 'Publish again' : 'Publish' }}</x-ui.button>
            @endif
            @if (! $isUsed)<x-ui.button variant="ghost" wire:click="delete" wire:confirm.danger="Delete this path? Its courses stay.">Delete</x-ui.button>@endif
        </div>
        @if ($courses->count() < ManagePath::FEWEST_COURSES)<p class="text-xs text-empower-subtle">Add at least {{ ManagePath::FEWEST_COURSES }} courses first.</p>@endif
    </x-ui.card>
</div>
