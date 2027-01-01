<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Actions\ManageCourse;
use App\Modules\Courses\Models\Course;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Courses')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $companyId;

    public string $title = '';

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function create(ManageCourse $manage): void
    {
        $company = $this->company();
        $this->validate(['title' => ['required', 'string', 'max:255']]);
        $this->redirectRoute('company.course', $manage->create($company, $this->title, auth()->user()), navigate: true);
    }

    private function company(): Company
    {
        $company = app(CompanyContext::class)->current();

        // The practice was switched in another tab: this page is out of date.
        abort_unless($company instanceof Company && $company->id === $this->companyId, 419);
        $this->authorize('manageCourses', $company);

        return $company;
    }

    public function render(): View
    {
        $company = $this->company();

        return $this->view([
            'own' => Course::query()->with('category')->where('owner_company_id', $company->id)->orderBy('title')->orderBy('id')->paginate(25, pageName: 'own'),
            'global' => Course::query()->with('category')->whereNull('owner_company_id')->availableTo($company)->orderBy('title')->orderBy('id')->paginate(25, pageName: 'global'),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Courses" description="Courses of your practice, and those Empower offers you.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'course' })">New course</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Your practice's courses</h2>
        @if ($own->isEmpty())
            <x-ui.empty-state title="Your practice has no courses of its own">Create one for training that only your practice needs, such as your own fire plan.</x-ui.empty-state>
        @else
            @php($hasPictures = $own->contains(fn ($course): bool => $course->image_path !== null))
            <x-ui.table caption="Your practice's courses">
                <x-slot:head><th scope="col">Title</th><th scope="col">Category</th><th scope="col">Status</th></x-slot:head>
                @foreach ($own as $course)
                    <tr wire:key="own-{{ $course->id }}">
                        <td><div class="flex items-center gap-3">@if ($hasPictures)<x-course-picture :$course class="w-16" />@endif<a href="{{ route('company.course', $course) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $course->title }}</a></div></td>
                        <td>{{ $course->category?->name ?? '–' }}</td>
                        <td><x-ui.badge :tone="$course->status->tone()">{{ $course->status->label() }}</x-ui.badge></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $own->links() }}
        @endif
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">From Empower</h2>
        @if ($global->isEmpty())
            <x-ui.empty-state title="No courses from Empower">Courses that Empower opens for your practice appear here.</x-ui.empty-state>
        @else
            @php($hasPictures = $global->contains(fn ($course): bool => $course->image_path !== null))
            <x-ui.table caption="Courses from Empower">
                <x-slot:head><th scope="col">Title</th><th scope="col">Category</th></x-slot:head>
                @foreach ($global as $course)
                    <tr wire:key="global-{{ $course->id }}">
                        <td><div class="flex items-center gap-3">@if ($hasPictures)<x-course-picture :$course class="w-16" />@endif<a href="{{ route('company.course.preview', $course) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $course->title }}</a></div></td>
                        <td>{{ $course->category?->name ?? '–' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $global->links() }}
        @endif
    </section>

    <x-ui.modal name="course" title="New course" submit="create">
        <x-ui.field name="title" label="Title" hint="It starts as a draft that only admins see." required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'course' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Create course</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
