<?php

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Actions\EnrollMembers;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Services\CourseProgress;
use App\Modules\Departments\Enums\DepartmentStatus;
use App\Modules\Departments\Services\DepartmentTree;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Enrollments')] class extends Component
{
    use WithPagination;

    private const PEOPLE_SHOWN = 20;

    #[Locked]
    public int $companyId;

    public string $find = '';

    /** @var list<string> member IDs */
    public array $people = [];

    /** "department-3" or "cohort-5": adds its people to the choice */
    public string $group = '';

    /** @var list<string> course IDs */
    public array $courses = [];

    public bool $repeat = false;

    public string $search = '';

    public string $status = '';

    public string $notice = '';

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);

        // From a person's page. It only ticks a box; the choice is checked when it is saved.
        if (($person = request()->integer('person')) > 0) {
            $this->people = [(string) $person];
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function updatedGroup(DepartmentTree $tree): void
    {
        $company = $this->company();
        [$kind, $id] = explode('-', $this->group.'-0');
        $this->group = '';
        $members = match ($kind) {
            // With the departments below it.
            'department' => DB::table('department_members')->whereIn('department_id', $tree->withBelow($company->id, [(int) $id])),
            'cohort' => DB::table('cohort_members')->where('cohort_id', $company->cohorts()->where('status', DepartmentStatus::Active)->findOrFail((int) $id)->id),
            default => abort(404),
        };
        $ids = $company->members()->where('membership_status', MembershipStatus::Active)->whereIn('id', $members->pluck('company_member_id'))->pluck('id')->map(strval(...))->all();
        $this->people = array_values(array_unique([...$this->people, ...$ids]));
        $this->resetErrorBag();

        if ($ids === []) {
            $this->addError('people', 'There is nobody active in this group.');
        }
    }

    public function enroll(EnrollMembers $enroll): void
    {
        $company = $this->company();
        $this->notice = '';
        $this->validate([
            'people' => ['required', 'array', 'max:500'],
            'people.*' => ['integer'],
            'courses' => ['required', 'array', 'max:50'],
            'courses.*' => ['integer'],
        ], [
            'people.required' => 'Choose at least one person.',
            'people.max' => 'Choose at most 500 people at a time.',
            'courses.required' => 'Choose at least one course.',
            'courses.max' => 'Choose at most 50 courses at a time.',
        ]);

        $batch = $enroll->handle($company, array_map(intval(...), $this->people), array_map(intval(...), $this->courses), $this->repeat, auth()->user());
        $this->reset('people', 'courses', 'repeat', 'find');
        $this->resetPage();
        $this->notice = implode(' ', array_filter([
            trans_choice('{1} 1 enrollment added.|[2,*] :count enrollments added.', $batch->enrolled),
            $batch->already_enrolled > 0 ? "Already enrolled: {$batch->already_enrolled}." : null,
            $batch->already_finished > 0 ? "Already finished, not added again: {$batch->already_finished}." : null,
        ]));
    }

    private function company(): Company
    {
        $company = app(CompanyContext::class)->current();

        // The practice was switched in another tab: this page is out of date.
        abort_unless($company instanceof Company && $company->id === $this->companyId, 419);
        $this->authorize('manageEnrollments', $company);

        return $company;
    }

    private function term(string $text): string
    {
        return '%'.addcslashes(trim($text), '%_\\').'%';
    }

    public function render(DepartmentTree $tree, CourseProgress $progress): View
    {
        $company = $this->company();
        $chosen = array_filter($this->people, is_numeric(...));
        $available = Course::query()->availableTo($company)->with(['prerequisites' => fn ($required) => $required->availableTo($company)])->orderBy('title')->orderBy('id')->get();
        $enrollments = Enrollment::query()->with(['member.user', 'course'])->where('company_id', $company->id)
            ->when(EnrollmentStatus::tryFrom($this->status), fn (Builder $query, EnrollmentStatus $status) => $query->where('status', $status))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->whereHas('member.user', fn (Builder $user) => $user->where(fn (Builder $match) => $match->where('name', 'like', $this->term($this->search))->orWhere('email', 'like', $this->term($this->search))))
                ->orWhereHas('course', fn (Builder $course) => $course->where('title', 'like', $this->term($this->search)))))
            ->latest('enrolled_at')->latest('id')->paginate(25);

        return $this->view([
            // The chosen people stay in the list, whatever is searched for.
            'members' => $company->members()->with('user')->where('membership_status', MembershipStatus::Active)
                ->join('users', 'users.id', '=', 'company_members.user_id')
                ->where(fn (Builder $either) => $either->whereIn('company_members.id', $chosen)
                    ->orWhere('users.name', 'like', $this->term($this->find))->orWhere('users.email', 'like', $this->term($this->find)))
                ->when($chosen !== [], fn (Builder $query) => $query->orderByRaw('company_members.id in ('.implode(',', array_fill(0, count($chosen), '?')).') desc', array_values($chosen)))
                ->orderBy('users.name')->orderBy('company_members.id')
                ->select('company_members.*')->limit(self::PEOPLE_SHOWN + count($chosen))->get(),
            'departments' => $tree->of($company->id),
            'cohorts' => $company->cohorts()->where('status', DepartmentStatus::Active)->orderBy('name')->get(),
            'available' => $available,
            'missing' => $available->whereIn('id', $this->courses)->flatMap->prerequisites->unique('id')->whereNotIn('id', $this->courses)->pluck('title'),
            'enrollments' => $enrollments,
            'progress' => $progress->for($enrollments->getCollection()),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Enrollments" description="Who in this practice takes which course.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.bulk-upload')" wire:navigate>Upload a list</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    <x-ui.card data-tour="new" title="Enroll people">
        <form wire:submit="enroll" class="flex flex-col gap-4">
            <div class="grid items-start gap-6 md:grid-cols-2">
                <fieldset class="flex min-w-0 flex-col gap-3">
                    <legend class="mb-2 text-sm font-semibold text-navy">People</legend>
                    <x-ui.field name="find" label="Find by name or email"><x-ui.input name="find" type="search" wire:model.live.debounce.300ms="find" /></x-ui.field>
                    <div class="flex max-h-64 flex-col overflow-y-auto rounded-lg border border-empower-field px-3 py-1 text-sm">
                        @forelse ($members as $member)
                            <label class="flex items-center gap-3 py-1.5" wire:key="person-{{ $member->id }}">
                                <input type="checkbox" value="{{ $member->id }}" wire:model="people" class="size-4 shrink-0 accent-navy">
                                <span class="min-w-0 break-words">{{ $member->user->name }}<span class="block text-xs text-empower-muted">{{ $member->user->email }}</span></span>
                            </label>
                        @empty
                            <p class="py-1.5 text-empower-muted">Nobody found.</p>
                        @endforelse
                    </div>
                    @if ($departments->isNotEmpty() || $cohorts->isNotEmpty())
                        <x-ui.field name="group" label="Or add a whole group">
                            <x-ui.select name="group" wire:model.live="group">
                                <option value="">Choose a group</option>
                                @if ($departments->isNotEmpty())<optgroup label="Departments">@foreach ($departments as $entry)<option value="department-{{ $entry['department']->id }}">{{ str_repeat('– ', $entry['depth']) }}{{ $entry['department']->name }}</option>@endforeach</optgroup>@endif
                                @if ($cohorts->isNotEmpty())<optgroup label="Training groups">@foreach ($cohorts as $cohort)<option value="cohort-{{ $cohort->id }}">{{ $cohort->name }}</option>@endforeach</optgroup>@endif
                            </x-ui.select>
                        </x-ui.field>
                    @endif
                    @if ($people !== [])<p class="text-xs text-empower-muted">Chosen: {{ count($people) }}</p>@endif
                    @error('people')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                </fieldset>

                <fieldset class="flex min-w-0 flex-col gap-3">
                    <legend class="mb-2 text-sm font-semibold text-navy">Courses</legend>
                    <div class="flex max-h-80 flex-col overflow-y-auto rounded-lg border border-empower-field px-3 py-1 text-sm">
                        @forelse ($available as $course)
                            <label class="flex items-center gap-3 py-1.5" wire:key="course-{{ $course->id }}">
                                <input type="checkbox" value="{{ $course->id }}" wire:model.live="courses" class="size-4 shrink-0 accent-navy">
                                <span class="min-w-0 break-words">{{ $course->title }}</span>
                            </label>
                        @empty
                            <p class="py-1.5 text-empower-muted">Your practice has no published courses yet.</p>
                        @endforelse
                    </div>
                    @error('courses')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                </fieldset>
            </div>

            @if ($missing->isNotEmpty())
                <x-ui.alert>These must be finished before the courses you chose can be opened: {{ $missing->join(', ') }}. Choose them too, unless people have finished them already.</x-ui.alert>
            @endif

            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="repeat" class="size-4 accent-navy"> People who already finished a course take it again</label>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="enroll">Enroll</x-ui.button>
                <span class="text-xs text-empower-muted">Each person gets one email with all of their new courses.</span>
            </div>
        </form>
    </x-ui.card>

    <section class="flex flex-col gap-3">
        <h2 class="text-lg font-semibold text-navy">All enrollments</h2>
        <div class="flex flex-wrap gap-4">
            <x-ui.field name="search" label="Search by person or course" class="w-full max-w-sm"><x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" /></x-ui.field>
            <x-ui.field name="status" label="Status" class="w-48">
                <x-ui.select name="status" wire:model.live="status">
                    <option value="">All</option>
                    @foreach (EnrollmentStatus::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
        </div>

        @if ($enrollments->isEmpty())
            <x-ui.empty-state title="No enrollments found">Enroll people above, or search for something else.</x-ui.empty-state>
        @else
            <x-ui.table caption="Enrollments">
                <x-slot:head><th scope="col">Person</th><th scope="col">Course</th><th scope="col">Enrolled</th><th scope="col">Progress</th><th scope="col">Status</th></x-slot:head>
                @foreach ($enrollments as $enrollment)
                    <tr wire:key="enrollment-{{ $enrollment->id }}">
                        <td><a href="{{ route('company.person', $enrollment->member) }}" wire:navigate class="font-medium text-accent-dark underline">{{ $enrollment->member->user->name }}</a></td>
                        <td>{{ $enrollment->course->title }}@if ($enrollment->cycle > 1)<span class="block text-xs text-empower-muted">Time {{ $enrollment->cycle }}</span>@endif</td>
                        <td>{{ $enrollment->enrolled_at->format('M j, Y') }}</td>
                        <td><x-ui.progress :progress="$progress[$enrollment->id]" :label="'Progress in '.$enrollment->course->title" class="w-32" /></td>
                        <td><x-ui.badge :tone="$enrollment->status->tone()">{{ $enrollment->status->label() }}</x-ui.badge></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $enrollments->links() }}
        @endif
    </section>
</div>
