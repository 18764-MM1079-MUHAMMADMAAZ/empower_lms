<?php

use App\Modules\Courses\Actions\DeleteCourse;
use App\Modules\Courses\Actions\ManageCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Quizzes\Actions\ChangeQuizSettings;
use App\Modules\Quizzes\Models\QuizSetting;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\SortsTable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Global courses')] class extends Component
{
    use SortsTable, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public string $title = '';

    public string $maxLeaves = '';

    public string $notice = '';

    public function mount(): void
    {
        $this->maxLeaves = (string) QuizSetting::current()->max_leaves;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** @return array<string, string> */
    protected function sortable(): array
    {
        return ['title' => 'title', 'status' => 'status', 'changed' => 'updated_at'];
    }

    public function create(ManageCourse $manage): void
    {
        $this->validate(['title' => ['required', 'string', 'max:255']]);
        $this->redirectRoute('platform.course', $manage->create(null, $this->title, auth()->user()), navigate: true);
    }

    public function saveQuizRules(ChangeQuizSettings $change): void
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Courses), 404);
        $this->resetErrorBag();
        $this->notice = '';
        $change->handle($this->maxLeaves, auth()->user());
        $this->notice = $this->maxLeaves === '' ? 'Leaving a quiz now only gives a warning, in all quizzes.' : 'All quizzes are now handed in after leaving '.trans_choice('{1} once|[2,*] :count times', (int) $this->maxLeaves).'.';
        $this->dispatch('close-modal', name: 'quiz-rules');
    }

    public function delete(int $courseId, DeleteCourse $delete): void
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Courses), 404);
        $this->resetErrorBag();
        $this->notice = '';
        $course = Course::query()->whereNull('owner_company_id')->findOrFail($courseId);
        $delete->handle($course, auth()->user());
        $this->notice = "“{$course->title}” is deleted.";
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Courses), 404);

        $courses = Course::query()->with('category')->addSelect(['courses.*', 'is_used' => Enrollment::query()->selectRaw('1')->whereColumn('course_id', 'courses.id')->limit(1)])->whereNull('owner_company_id')->where('title', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%');

        return $this->view(['courses' => $this->sorted($courses, 'id')->paginate(25), 'sorting' => $this->sorting()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Global courses" description="Courses that Empower offers to practices.">
        <x-slot:actions>
            <x-ui.button variant="secondary" x-data x-on:click="$dispatch('open-modal', { name: 'quiz-rules' })">Quiz rules</x-ui.button>
            <x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'course' })">New course</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.toolbar data-tour="search">
        <x-ui.field name="search" label="Search by title"><x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" /></x-ui.field>
    </x-ui.toolbar>

    @error('delete')
        <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
    @enderror
    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @if ($courses->isEmpty())
        <x-ui.empty-state :title="$search === '' ? 'No courses yet' : 'No course has this title'">{{ $search === '' ? 'A new course starts as a draft. Practices see it once it is published and offered to them.' : 'Try another word from the title.' }}</x-ui.empty-state>
    @else
        @php($hasPictures = $courses->contains(fn ($course): bool => $course->image_path !== null))
        <x-ui.table caption="Global courses">
            <x-slot:head><x-ui.th sort="title" :$sorting>Title</x-ui.th><x-ui.th>Category</x-ui.th><x-ui.th>Offered to</x-ui.th><x-ui.th sort="changed" :$sorting>Last changed</x-ui.th><x-ui.th sort="status" :$sorting>Status</x-ui.th><x-ui.th><span class="sr-only">Action</span></x-ui.th></x-slot:head>
            @foreach ($courses as $course)
                <tr wire:key="{{ $course->id }}">
                    <td><div class="flex items-center gap-3">@if ($hasPictures)<x-course-picture :$course class="w-16" />@endif<a href="{{ route('platform.course', $course) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $course->title }}</a></div></td>
                    <td>{{ $course->category?->name ?? '–' }}</td>
                    <td>{{ $course->is_available_by_default ? 'Every practice' : 'Selected practices' }}</td>
                    <td class="whitespace-nowrap">{{ $course->updated_at->local()->format('M j, Y') }}</td>
                    <td><x-ui.badge :tone="$course->status->tone()">{{ $course->status->label() }}</x-ui.badge></td>
                    <td class="text-right">@if (! $course->is_used)<x-ui.button variant="ghost" wire:click="delete({{ $course->id }})" wire:confirm.danger="Delete “{{ $course->title }}” for good, with its lessons, files and course rules? This cannot be undone.">Delete<span class="sr-only"> {{ $course->title }}</span></x-ui.button>@endif</td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $courses->links() }}
    @endif

    <x-ui.modal name="quiz-rules" title="Rules for all quizzes" submit="saveQuizRules">
        <x-ui.field name="maxLeaves" label="Hand in after leaving this many times" hint="Empty: only warn. A call or a pop-up can count as leaving too."><x-ui.input name="maxLeaves" type="number" min="1" max="100" wire:model="maxLeaves" /></x-ui.field>
        <p class="text-empower-subtle">Saving sets this for every quiz, also those of practices, and replaces a number that was set for a single quiz. New quizzes start with it. Someone who is taking a quiz right now keeps the rule they started with.</p>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'quiz-rules' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Save for all quizzes</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>

    <x-ui.modal name="course" title="New course" submit="create">
        <x-ui.field name="title" label="Title" hint="It starts as a draft that no practice sees." required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'course' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Create course</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
