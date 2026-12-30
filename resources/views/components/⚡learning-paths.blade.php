<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Paths\Actions\ManagePath;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** The paths of the open practice with those that Empower offers it, or all paths of Empower when no company is given. */
new class extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $companyId = null;

    public string $title = '';

    public function create(ManagePath $manage): void
    {
        $this->authorizeScope();
        $this->validate(['title' => ['required', 'string', 'max:255']]);
        $this->redirectRoute($this->companyId === null ? 'platform.path' : 'company.path', $manage->create($this->companyId, $this->title, auth()->user()), navigate: true);
    }

    private function authorizeScope(): void
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Paths), 404);
    }

    public function render(): View
    {
        $this->authorizeScope();
        $counts = fn (Builder $query): Builder => $query->withCount(['courses', 'members' => fn (Builder $members) => $members->when($this->companyId !== null, fn (Builder $own) => $own->where('company_id', $this->companyId))])->orderBy('title')->orderBy('id');

        return $this->view([
            'paths' => $counts(LearningPath::query()->where('owner_company_id', $this->companyId))->paginate(25),
            'offered' => $this->companyId === null ? collect() : $counts(LearningPath::query()->offeredTo(Company::query()->findOrFail($this->companyId))->whereNull('owner_company_id'))->get(),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    @foreach (array_filter([$companyId === null ? 'Learning paths' : "Your practice's paths" => $paths, 'From Empower' => $companyId === null ? null : $offered]) as $heading => $list)
        <section class="flex flex-col gap-3" wire:key="{{ $heading }}">
            <h2 @class(['text-base font-semibold text-navy', 'sr-only' => $companyId === null])>{{ $heading }}</h2>
            @if ($list->isEmpty())
                <x-ui.empty-state :title="$heading === 'From Empower' ? 'No paths from Empower' : 'No learning paths yet'">{{ $heading === 'From Empower' ? 'Paths that Empower offers to practices appear here.' : 'Make one for training that belongs together, such as the first weeks of new staff.' }}</x-ui.empty-state>
            @else
                <x-ui.table :caption="$heading">
                    <x-slot:head><th scope="col">Title</th><th scope="col" class="num">Courses</th><th scope="col" class="num">People</th><th scope="col">Status</th></x-slot:head>
                    @foreach ($list as $path)
                        <tr wire:key="path-{{ $path->id }}">
                            <td><a href="{{ route($companyId === null ? 'platform.path' : 'company.path', $path) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $path->title }}</a></td>
                            <td class="num">{{ $path->courses_count }}</td>
                            <td class="num">{{ number_format($path->members_count) }}</td>
                            <td><x-ui.badge :tone="$path->status->tone()">{{ $path->status->label() }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </section>
    @endforeach
    {{ $paths->links() }}

    <x-ui.modal name="path" title="New learning path" submit="create">
        <x-ui.field name="title" label="Title" hint="It starts as a draft. Next you choose its courses." required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'path' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Create path</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
