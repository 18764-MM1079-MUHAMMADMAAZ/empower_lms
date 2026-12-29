<?php

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Course categories')] class extends Component
{
    public string $name = '';

    #[Locked]
    public ?int $editing = null;

    public function save(AuditLogger $audit): void
    {
        $this->authorizeAdmin();
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:100', Rule::unique('course_categories', 'name')->ignore($this->editing)]]);

        DB::transaction(function () use ($audit): void {
            $category = $this->editing === null ? new CourseCategory : CourseCategory::query()->findOrFail($this->editing);
            $before = $category->exists ? ['name' => $category->name] : null;
            $category->fill(['name' => $this->name])->save();
            $audit->record(AuditAction::CourseCategoryChanged, $category, actor: auth()->user(), before: $before, after: ['name' => $category->name]);
        });

        $this->reset('name', 'editing');
    }

    public function edit(int $categoryId): void
    {
        $this->authorizeAdmin();
        $category = CourseCategory::query()->findOrFail($categoryId);
        [$this->editing, $this->name] = [$category->id, $category->name];
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->reset('name', 'editing');
        $this->resetErrorBag();
    }

    public function delete(int $categoryId, AuditLogger $audit): void
    {
        $this->resetErrorBag();
        $this->authorizeAdmin();

        DB::transaction(function () use ($categoryId, $audit): void {
            $category = CourseCategory::query()->lockForUpdate()->findOrFail($categoryId);

            // The page offers this for unused ones only; a course may have been added since.
            if ($category->courses()->exists()) {
                $this->addError('name', "“{$category->name}” is used by a course and stays.");

                return;
            }

            $category->delete();
            $audit->record(AuditAction::CourseCategoryChanged, $category, actor: auth()->user(), before: ['name' => $category->name]);
        });

        if ($this->editing === $categoryId) {
            $this->reset('name', 'editing');
        }
    }

    private function authorizeAdmin(): void
    {
        abort_unless(app(PlatformAccess::class)->isAdmin(auth()->user()), 404);
    }

    public function render(): View
    {
        $this->authorizeAdmin();

        return $this->view(['categories' => CourseCategory::query()->withCount('courses')->orderBy('name')->get()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Course categories" description="One list for all courses, including those of practices." />

    <x-ui.card data-tour="new" :title="$editing === null ? 'New category' : 'Rename category'">
        <form wire:submit="save" class="flex max-w-lg flex-col gap-4">
            <x-ui.field name="name" label="Name" required><x-ui.input name="name" wire:model="name" maxlength="100" /></x-ui.field>
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="submit">{{ $editing === null ? 'Add category' : 'Save name' }}</x-ui.button>
                @if ($editing !== null)
                    <x-ui.button variant="ghost" wire:click="cancel">Cancel</x-ui.button>
                @endif
            </div>
        </form>
    </x-ui.card>

    @if ($categories->isEmpty())
        <x-ui.empty-state title="No categories yet">Add the first one above.</x-ui.empty-state>
    @else
        <x-ui.table caption="Course categories">
            <x-slot:head><th scope="col">Name</th><th scope="col">Courses</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($categories as $category)
                <tr wire:key="{{ $category->id }}">
                    <td>{{ $category->name }}</td>
                    <td>{{ $category->courses_count }}</td>
                    <td>
                        <div class="flex justify-end gap-2">
                            <x-ui.button variant="ghost" wire:click="edit({{ $category->id }})">Rename<span class="sr-only"> {{ $category->name }}</span></x-ui.button>
                            @if ($category->courses_count === 0)
                                <x-ui.button variant="ghost" wire:click="delete({{ $category->id }})" wire:confirm="Delete the category {{ $category->name }}?">Delete<span class="sr-only"> {{ $category->name }}</span></x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</div>
