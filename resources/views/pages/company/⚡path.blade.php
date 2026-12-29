<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Paths\Actions\LeavePath;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Paths\Services\PathProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** One path with the people of the practice who are on it. A path of Empower can only be used, not changed. */
new #[Layout('layouts::portal'), Title('Learning path')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $pathId;

    public string $notice = '';

    public function mount(LearningPath $path): void
    {
        $this->pathId = $path->id;
    }

    /** The title may be new. */
    #[On('path-saved')]
    public function refreshTitle(): void {}

    public function leave(int $entryId, LeavePath $leave): void
    {
        $company = $this->company();
        $entry = $this->path($company)->members()->with('member.user')->where('company_id', $company->id)->findOrFail($entryId);
        $leave->handle($entry, auth()->user());
        $this->notice = "{$entry->member->user->name} is no longer on this path. Their courses stay.";
    }

    private function company(): Company
    {
        $this->notice = '';
        $company = app(CompanyContext::class)->current() ?? abort(403);
        $this->authorize('manageCourses', $company);

        return $company;
    }

    private function path(Company $company): LearningPath
    {
        // One of Empower only while it is offered, or while people of the practice are on it.
        return LearningPath::query()->where(fn (Builder $either) => $either->where('owner_company_id', $company->id)
            ->orWhere(fn (Builder $global) => $global->whereNull('owner_company_id')->where(fn (Builder $seen) => $seen->where('status', CourseStatus::Published)->orWhereHas('members', fn (Builder $member) => $member->where('company_id', $company->id)))))
            ->findOrFail($this->pathId);
    }

    public function render(PathProgress $progress): View
    {
        $notice = $this->notice;
        $company = $this->company();
        $this->notice = $notice;
        $path = $this->path($company);
        $people = $path->members()->with('member.user')->where('learning_path_members.company_id', $company->id)
            ->join('company_members', 'company_members.id', '=', 'learning_path_members.company_member_id')->join('users', 'users.id', '=', 'company_members.user_id')
            ->select('learning_path_members.*')->orderBy('users.name')->orderBy('learning_path_members.id')->paginate(25);

        return $this->view(['company' => $company, 'path' => $path, 'courses' => $path->courses()->get(), 'people' => $people, 'progress' => $progress->for($path, $people->pluck('company_member_id')->all())]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$path->title" :description="$path->owner_company_id === null ? 'A learning path from Empower.' : 'A learning path of your practice.'">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.paths')" wire:navigate>All paths</x-ui.button>@if ($path->status === CourseStatus::Published)<x-ui.button :href="route('company.enrollments', ['path' => $path->id])" wire:navigate>Enroll people</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')<x-ui.alert tone="success">{{ $notice }}</x-ui.alert>@endif

    @if ($path->owner_company_id !== null)
        <livewire:path-editor :company-id="$company->id" :path-id="$path->id" />
    @else
        <x-ui.card data-tour="courses" title="Courses in their order">
            @if ($path->description !== null)<p class="max-w-prose text-sm">{{ $path->description }}</p>@endif
            <ol class="list-decimal pl-5 text-sm marker:text-empower-subtle">@foreach ($courses as $course)<li class="py-1" wire:key="course-{{ $course->id }}">{{ $course->title }}</li>@endforeach</ol>
            <p class="text-xs text-empower-subtle">People get only those courses that your practice can use.</p>
        </x-ui.card>
    @endif

    <section data-tour="people" class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">People on this path <span class="text-sm font-normal text-empower-subtle">({{ number_format($people->total()) }})</span></h2>
        @if ($people->isEmpty())
            <x-ui.empty-state title="Nobody yet">Once the path is published, choose it when you enroll people.</x-ui.empty-state>
        @else
            <x-ui.table caption="People on this path">
                <x-slot:head><th scope="col">Person</th><th scope="col">Since</th><th scope="col">Finished courses</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
                @foreach ($people as $entry)
                    <tr wire:key="member-{{ $entry->id }}">
                        <td><a href="{{ route('company.person', $entry->company_member_id) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $entry->member->user->name }}</a></td>
                        <td class="whitespace-nowrap">{{ $entry->added_at->local()->format('M j, Y') }}</td>
                        <td>@if (isset($progress[$entry->company_member_id]))<span class="flex items-center gap-3"><x-ui.progress :progress="$progress[$entry->company_member_id]" :label="'Progress of '.$entry->member->user->name" class="w-32" /><span class="text-xs whitespace-nowrap text-empower-subtle">{{ $progress[$entry->company_member_id]->done }} of {{ $progress[$entry->company_member_id]->total }}</span></span>@else–@endif</td>
                        <td class="text-right"><x-ui.button variant="ghost" wire:click="leave({{ $entry->id }})" wire:confirm="Take {{ $entry->member->user->name }} off this path? They keep the courses and can take them in any order.">Take off<span class="sr-only"> {{ $entry->member->user->name }}</span></x-ui.button></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $people->links() }}
        @endif
    </section>
</div>
