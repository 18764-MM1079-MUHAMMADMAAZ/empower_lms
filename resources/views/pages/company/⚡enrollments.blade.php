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
use App\Modules\Paths\Models\LearningPath;
use App\Support\LocalTime;
use App\Support\SortsTable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Enrollments')] class extends Component
{
    use SortsTable, WithPagination;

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

    /** @var list<string> learning path IDs */
    public array $paths = [];

    public bool $repeat = false;

    public string $dueOn = '';

    public string $search = '';

    /** One of EnrollmentStatus, or "overdue" */
    #[Url(except: '')]
    public string $status = '';

    public string $notice = '';

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);

        // From a person's page. It only ticks a box; the choice is checked when it is saved.
        if (($person = request()->integer('person')) > 0) {
            $this->people = [(string) $person];
        }

        if (($path = request()->integer('path')) > 0) {
            $this->paths = [(string) $path];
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
            'courses' => ['required_without:paths', 'array', 'max:50'],
            'courses.*' => ['integer'],
            'paths' => ['array', 'max:10'],
            'paths.*' => ['integer'],
            'dueOn' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::today()],
        ], [
            'people.required' => 'Choose at least one person.',
            'people.max' => 'Choose at most 500 people at a time.',
            'courses.required_without' => 'Choose at least one course or learning path.',
            'paths.max' => 'Choose at most 10 learning paths at a time.',
            'courses.max' => 'Choose at most 50 courses at a time.',
            'dueOn.*' => 'Choose today or a later day.',
        ]);

        $batch = $enroll->handle($company, array_map(intval(...), $this->people), array_map(intval(...), $this->courses), $this->repeat, auth()->user(), $this->dueOn ?: null, array_map(intval(...), $this->paths));
        $this->reset('people', 'courses', 'paths', 'repeat', 'find', 'dueOn');
        $this->resetPage();
        $this->dispatch('close-modal', name: 'enroll');
        $this->notice = implode(' ', array_filter([
            trans_choice('{0} The learning path is set, with no new courses.|{1} 1 enrollment added.|[2,*] :count enrollments added.', $batch->enrolled),
            $batch->already_enrolled > 0 ? "Already enrolled: {$batch->already_enrolled}." : null,
            $batch->already_finished > 0 ? "Already finished, not added again: {$batch->already_finished}." : null,
        ]));
    }

    /** @return array<string, string> */
    protected function sortable(): array
    {
        return ['enrolled' => 'enrollments.enrolled_at', 'due' => 'enrollments.due_on', 'person' => 'users.name', 'course' => 'courses.title', 'status' => 'enrollments.status'];
    }

    protected function startsDescending(): bool
    {
        return true;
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
        $enrollments = Enrollment::query()->with(['member.user', 'course'])->where('enrollments.company_id', $company->id)
            ->join('company_members', 'company_members.id', '=', 'enrollments.company_member_id')->join('users', 'users.id', '=', 'company_members.user_id')->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->when($this->status === 'overdue', fn (Builder $query) => $query->overdue())
            ->when(EnrollmentStatus::tryFrom($this->status), fn (Builder $query, EnrollmentStatus $status) => $query->where('enrollments.status', $status))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->whereHas('member.user', fn (Builder $user) => $user->where(fn (Builder $match) => $match->where('name', 'like', $this->term($this->search))->orWhere('email', 'like', $this->term($this->search))))
                ->orWhereHas('course', fn (Builder $course) => $course->where('title', 'like', $this->term($this->search)))))
            ->select('enrollments.*');
        $enrollments = $this->sorted($enrollments, 'enrollments.id')->paginate(25);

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
            'learningPaths' => LearningPath::query()->offeredTo($company)->withCount('courses')->orderBy('title')->orderBy('id')->get(),
            'available' => $available,
            'missing' => $available->whereIn('id', $this->courses)->flatMap->prerequisites->unique('id')->whereNotIn('id', $this->courses)->pluck('title'),
            'enrollments' => $enrollments,
            'sorting' => $this->sorting(),
            'progress' => $progress->for($enrollments->getCollection()),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Enrollments" description="Who in this practice takes which course.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.bulk-upload')" wire:navigate>Upload a list</x-ui.button><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'enroll' })">Enroll people</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    <section class="flex flex-col gap-6">
        <h2 class="sr-only">All enrollments</h2>
        <x-ui.toolbar>
            <x-ui.field name="search" label="Search by person or course"><x-ui.input name="search" type="search" wire:model.live.debounce.300ms="search" /></x-ui.field>
            <x-ui.field name="status" label="Status">
                <x-ui.select name="status" wire:model.live="status">
                    <option value="">All</option>
                    @foreach (EnrollmentStatus::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                    <option value="overdue">Late</option>
                </x-ui.select>
            </x-ui.field>
        </x-ui.toolbar>

        @if ($enrollments->isEmpty())
            <x-ui.empty-state title="No enrollments found">Enroll people, or change the search.</x-ui.empty-state>
        @else
            <x-ui.table caption="Enrollments">
                <x-slot:head><x-ui.th sort="person" :$sorting>Person</x-ui.th><x-ui.th sort="course" :$sorting>Course</x-ui.th><x-ui.th sort="enrolled" :$sorting>Enrolled</x-ui.th><x-ui.th sort="due" :$sorting>Due</x-ui.th><x-ui.th>Progress</x-ui.th><x-ui.th sort="status" :$sorting>Status</x-ui.th></x-slot:head>
                @foreach ($enrollments as $enrollment)
                    <tr wire:key="enrollment-{{ $enrollment->id }}">
                        <td><a href="{{ route('company.person', $enrollment->member) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $enrollment->member->user->name }}</a></td>
                        <td>{{ $enrollment->course->title }}@if ($enrollment->cycle > 1)<span class="block text-xs text-empower-subtle">Time {{ $enrollment->cycle }}</span>@endif</td>
                        <td class="whitespace-nowrap">{{ $enrollment->enrolled_at->local()->format('M j, Y') }}</td>
                        <td class="whitespace-nowrap">{{ $enrollment->status->isOpen() ? ($enrollment->due_on?->format('M j, Y') ?? '–') : '–' }}@if ($enrollment->isOverdue())<div><x-ui.badge tone="danger">Late</x-ui.badge></div>@endif</td>
                        <td><x-ui.progress :progress="$progress[$enrollment->id]" :label="'Progress in '.$enrollment->course->title" class="w-32" /></td>
                        <td><x-ui.badge :tone="$enrollment->status->tone()">{{ $enrollment->status->label() }}</x-ui.badge></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $enrollments->links() }}
        @endif
    </section>

    <x-ui.modal name="enroll" title="Enroll people" submit="enroll" isWide :isOpen="$people !== [] || $paths !== []">
        <div class="grid items-start gap-6 md:grid-cols-2">
            <fieldset class="flex min-w-0 flex-col gap-3">
                <legend class="mb-2 text-sm font-semibold text-navy">People</legend>
                <x-ui.field name="find" label="Find by name or email"><x-ui.input name="find" type="search" wire:model.live.debounce.300ms="find" /></x-ui.field>
                <div class="flex max-h-64 flex-col overflow-y-auto rounded-lg border border-empower-field px-3 py-1 text-sm">
                    @forelse ($members as $member)
                        <label class="flex items-center gap-3 py-1.5" wire:key="person-{{ $member->id }}">
                            <input type="checkbox" value="{{ $member->id }}" wire:model="people" class="size-4 shrink-0 accent-navy">
                            <span class="min-w-0 break-words">{{ $member->user->name }}<span class="block text-xs text-empower-subtle">{{ $member->user->email }}</span></span>
                        </label>
                    @empty
                        <p class="py-1.5 text-empower-subtle">Nobody found.</p>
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
                @if ($people !== [])<p class="text-xs text-empower-subtle">Chosen: {{ count($people) }}</p>@endif
                <x-ui.error name="people" />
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
                        <p class="py-1.5 text-empower-subtle">Your practice has no published courses yet.</p>
                    @endforelse
                </div>
                <x-ui.error name="courses" />
                @if ($learningPaths->isNotEmpty())
                    <p class="text-sm font-medium">Or a learning path <span class="font-normal text-empower-subtle">(its courses, one after the other)</span></p>
                    <div class="flex max-h-40 flex-col overflow-y-auto rounded-lg border border-empower-field px-3 py-1 text-sm">
                        @foreach ($learningPaths as $path)
                            <label class="flex items-center gap-3 py-1.5" wire:key="path-{{ $path->id }}">
                                <input type="checkbox" value="{{ $path->id }}" wire:model="paths" class="size-4 shrink-0 accent-navy">
                                <span class="min-w-0 break-words">{{ $path->title }} <span class="text-xs text-empower-subtle">{{ trans_choice('{1} 1 course|[2,*] :count courses', $path->courses_count) }}</span></span>
                            </label>
                        @endforeach
                    </div>
                @endif
                <x-ui.error name="paths" />
            </fieldset>
        </div>

        @if ($missing->isNotEmpty())
            <x-ui.alert>These must be finished before the courses you chose can be opened: {{ $missing->join(', ') }}. Choose them too, unless people have finished them already.</x-ui.alert>
        @endif

        <x-ui.field name="dueOn" label="Finish by" hint="Empty: the time that the course itself gives, if it has one." class="max-w-xs"><x-ui.input name="dueOn" type="date" wire:model="dueOn" :min="LocalTime::today()" /></x-ui.field>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="repeat" class="size-4 accent-navy"> People who already finished a course take it again</label>
        <p class="text-xs text-empower-subtle">Each person gets one email with all of their new courses.</p>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'enroll' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Enroll</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
