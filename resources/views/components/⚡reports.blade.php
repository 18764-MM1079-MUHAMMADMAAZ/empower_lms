<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use App\Modules\Departments\Services\DepartmentTree;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Reports\Services\ReportBuilder;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    /** null for all companies together */
    #[Locked]
    public ?int $companyId = null;

    #[Url(except: 'people')]
    public string $report = 'people';

    #[Url(except: '')]
    public string $departmentId = '';

    #[Url(except: '')]
    public string $courseId = '';

    #[Url(except: '')]
    public string $person = '';

    #[Url(except: '')]
    public string $practice = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $until = '';

    public function updated(): void
    {
        $this->resetPage();
        $this->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d']]);
    }

    private function kind(): ReportKind
    {
        $kinds = app(ReportAccess::class)->kinds(auth()->user(), $this->companyId);
        abort_if($kinds === [], $this->companyId === null ? 404 : 403);
        $kind = ReportKind::tryFrom($this->report);

        return in_array($kind, $kinds, true) ? $kind : $kinds[0];
    }

    private function filters(): ReportFilters
    {
        return ReportFilters::of($this->only(['departmentId', 'courseId', 'person', 'practice', 'from', 'until']));
    }

    public function render(ReportAccess $access, ReportBuilder $reports, CompanyContext $context, DepartmentTree $tree, PeopleAccess $people, CompanyAccess $rights): View
    {
        // The practice was switched in another tab: this page is out of date.
        abort_unless($this->companyId === null || $context->current()?->id === $this->companyId, 419);

        $kind = $this->kind();
        $user = auth()->user();
        $columns = $reports->columns($kind, $this->companyId === null);
        $rows = $reports->query($kind, $user, $this->companyId, $this->filters())->paginate(25);
        $departments = $this->companyId === null ? collect() : $tree->of($this->companyId);

        if ($this->companyId !== null && ! $rights->allows($user, $this->companyId, CompanyPermission::ViewReports)) {
            $managed = $people->managedDepartments($user, $this->companyId);
            $departments = $departments->filter(fn (array $entry): bool => in_array($entry['department']->id, $managed, true));
        }

        return $this->view([
            'kind' => $kind,
            'kinds' => $access->kinds($user, $this->companyId),
            'columns' => $columns,
            'rows' => $rows,
            'cells' => $rows->getCollection()->map(fn (object $row): array => $reports->row($kind, $row, $columns)),
            'departments' => $departments,
            'courses' => ! $kind->isAboutCourses() ? collect() : Course::query()->when($this->companyId !== null, fn ($course) => $course
                ->whereIn('id', Enrollment::query()->select('course_id')->where('company_id', $this->companyId)->whereIn('company_member_id', $people->reportable($user, $this->companyId)->select('company_members.id'))))
                ->orderBy('title')->orderBy('id')->pluck('title', 'id'),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.field name="report" label="Report">
            <x-ui.select name="report" wire:model.live="report">
                @foreach ($kinds as $option)<option value="{{ $option->value }}" @selected($option === $kind)>{{ $option->label() }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        @if ($companyId === null && ! in_array($kind, [ReportKind::FailedSetups, ReportKind::IntegrationErrors], true))
            <x-ui.field name="practice" label="Practice"><x-ui.input name="practice" type="search" wire:model.live.debounce.300ms="practice" /></x-ui.field>
        @endif
        @if ($kind->isAboutPeople())
            <x-ui.field name="person" label="Person"><x-ui.input name="person" type="search" wire:model.live.debounce.300ms="person" /></x-ui.field>
            @if ($departments->isNotEmpty())
                <x-ui.field name="departmentId" label="Department">
                    <x-ui.select name="departmentId" wire:model.live="departmentId">
                        <option value="">All</option>
                        @foreach ($departments as $entry)<option value="{{ $entry['department']->id }}">{{ str_repeat('– ', $entry['depth']) }}{{ $entry['department']->name }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
            @endif
        @endif
        @if ($kind->isAboutCourses())
            <x-ui.field name="courseId" label="Course">
                <x-ui.select name="courseId" wire:model.live="courseId">
                    <option value="">All</option>
                    @foreach ($courses as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
        @endif
        @if ($kind->dateLabel() !== null)
            <x-ui.field name="from" :label="$kind->dateLabel().' from'"><x-ui.input name="from" type="date" wire:model.live="from" /></x-ui.field>
            <x-ui.field name="until" :label="$kind->dateLabel().' until'"><x-ui.input name="until" type="date" wire:model.live="until" /></x-ui.field>
        @endif
    </div>

    <section class="flex flex-col gap-3">
        <h2 class="text-lg font-semibold text-navy">{{ $kind->label() }} <span class="text-sm font-normal text-empower-subtle">({{ number_format($rows->total()) }})</span></h2>
        @if ($rows->isEmpty())
            <x-ui.empty-state title="Nothing to show">There is nothing in this report, or the filters leave nothing over.</x-ui.empty-state>
        @else
            <x-ui.table :caption="$kind->label()">
                <x-slot:head>@foreach ($columns as [$title])<th scope="col">{{ $title }}</th>@endforeach</x-slot:head>
                @foreach ($cells as $index => $cell)
                    <tr wire:key="{{ $kind->value }}-{{ $rows[$index]->row_id }}">
                        @foreach ($cell as $name => $value)<td @class(['font-medium' => $loop->first, 'whitespace-nowrap' => ! in_array($columns[$name][1], ['text'], true), 'break-words' => $columns[$name][1] === 'text'])>{{ $value ?? '–' }}</td>@endforeach
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $rows->links() }}
        @endif
    </section>
</div>
