<?php

use App\Modules\Courses\Actions\ManageCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Global courses')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public string $title = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(ManageCourse $manage): void
    {
        $this->validate(['title' => ['required', 'string', 'max:255']]);
        $this->redirectRoute('platform.course', $manage->create(null, $this->title, auth()->user()), navigate: true);
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        return $this->view(['courses' => Course::query()->with('category')->whereNull('owner_company_id')
            ->where('title', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%')
            ->orderBy('title')->orderBy('id')->paginate(25)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Global courses" description="Courses that Empower offers to practices." />

    <x-ui.card data-tour="new" title="New course">
        <form wire:submit="create" class="flex max-w-lg flex-col gap-4">
            <x-ui.field name="title" label="Title" hint="It starts as a draft that no practice sees." required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
            <div><x-ui.button type="submit">Create course</x-ui.button></div>
        </form>
    </x-ui.card>

    <x-ui.field data-tour="search" name="search" label="Search by title" class="max-w-sm">
        <x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" />
    </x-ui.field>

    @if ($courses->isEmpty())
        <x-ui.empty-state title="No courses found">Create one above or try another title.</x-ui.empty-state>
    @else
        <x-ui.table caption="Global courses">
            <x-slot:head><th scope="col">Title</th><th scope="col">Category</th><th scope="col">For</th><th scope="col">Status</th></x-slot:head>
            @foreach ($courses as $course)
                <tr wire:key="{{ $course->id }}">
                    <td><a href="{{ route('platform.course', $course) }}" wire:navigate class="font-medium text-accent-dark underline">{{ $course->title }}</a></td>
                    <td>{{ $course->category?->name ?? '—' }}</td>
                    <td>{{ $course->is_available_by_default ? 'Every practice' : 'Selected practices' }}</td>
                    <td><x-ui.badge :tone="$course->status->tone()">{{ $course->status->label() }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $courses->links() }}
    @endif
</div>
