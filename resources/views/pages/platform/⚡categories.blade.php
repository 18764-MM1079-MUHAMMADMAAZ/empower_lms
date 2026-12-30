<?php

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Course categories')] class extends Component
{
    private const TAKEN = 'Another category has this name. Please choose another one.';

    public string $name = '';

    public string $notice = '';

    #[Locked]
    public ?int $editing = null;

    public function save(AuditLogger $audit): void
    {
        $this->authorizeAdmin();
        $this->notice = '';
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:100', Rule::unique('course_categories', 'name')->ignore($this->editing)]], ['name.unique' => self::TAKEN]);
        $isNew = $this->editing === null;
        $name = $this->name;

        try {
            DB::transaction(function () use ($audit): void {
                $category = $this->editing === null ? new CourseCategory : CourseCategory::query()->findOrFail($this->editing);
                $before = $category->exists ? ['name' => $category->name] : null;
                $category->fill(['name' => $this->name])->save();
                $audit->record(AuditAction::CourseCategoryChanged, $category, actor: auth()->user(), before: $before, after: ['name' => $category->name]);
            });
        } catch (UniqueConstraintViolationException) {
            // Someone else saved the same name at the same moment.
            throw ValidationException::withMessages(['name' => self::TAKEN]);
        }

        $this->reset('name', 'editing');
        $this->notice = $isNew ? "The category “{$name}” is added." : "The category is now called “{$name}”.";
        $this->dispatch('close-modal', name: 'category');
    }

    public function edit(int $categoryId): void
    {
        $this->authorizeAdmin();
        $category = CourseCategory::query()->findOrFail($categoryId);
        [$this->editing, $this->name] = [$category->id, $category->name];
        $this->resetErrorBag();
        $this->dispatch('open-modal', name: 'category');
    }

    public function add(): void
    {
        $this->authorizeAdmin();
        $this->reset('name', 'editing');
        $this->resetErrorBag();
        $this->dispatch('open-modal', name: 'category');
    }

    public function delete(int $categoryId, AuditLogger $audit): void
    {
        $this->resetErrorBag();
        $this->notice = '';
        $this->authorizeAdmin();

        DB::transaction(function () use ($categoryId, $audit): void {
            $category = CourseCategory::query()->lockForUpdate()->findOrFail($categoryId);

            // The page offers this for unused ones only; a course may have been added since.
            if ($category->courses()->exists()) {
                $this->addError('category', "“{$category->name}” is used by a course and stays.");

                return;
            }

            $category->delete();
            $this->notice = "The category “{$category->name}” is deleted.";
            $audit->record(AuditAction::CourseCategoryChanged, $category, actor: auth()->user(), before: ['name' => $category->name]);
        });

        if ($this->editing === $categoryId) {
            $this->reset('name', 'editing');
        }
    }

    private function authorizeAdmin(): void
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Categories), 404);
    }

    public function render(): View
    {
        $this->authorizeAdmin();

        return $this->view(['categories' => CourseCategory::query()->withCount('courses')->orderBy('name')->get()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Course categories" description="One list for all courses, including those of practices.">
        <x-slot:actions><x-ui.button wire:click="add">New category</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @error('category')
        <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
    @enderror

    @if ($categories->isEmpty())
        <x-ui.empty-state title="No categories yet">Categories group the courses in lists and reports.</x-ui.empty-state>
    @else
        <x-ui.table caption="Course categories">
            <x-slot:head><th scope="col">Name</th><th scope="col" class="num">Courses</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($categories as $category)
                <tr wire:key="{{ $category->id }}">
                    <td>{{ $category->name }}</td>
                    <td class="num">{{ $category->courses_count }}</td>
                    <td>
                        <div class="flex justify-end gap-2">
                            <x-ui.button variant="ghost" wire:click="edit({{ $category->id }})">Rename<span class="sr-only"> {{ $category->name }}</span></x-ui.button>
                            @if ($category->courses_count === 0)
                                <x-ui.button variant="ghost" wire:click="delete({{ $category->id }})" wire:confirm.danger="Delete the category {{ $category->name }}?">Delete<span class="sr-only"> {{ $category->name }}</span></x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    <x-ui.modal name="category" :title="$editing === null ? 'New category' : 'Rename category'" submit="save">
        <x-ui.field name="name" label="Name" required><x-ui.input name="name" wire:model="name" maxlength="100" /></x-ui.field>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'category' })">Cancel</x-ui.button>
            <x-ui.button type="submit">{{ $editing === null ? 'Add category' : 'Save name' }}</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
