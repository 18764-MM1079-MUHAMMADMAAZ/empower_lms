<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use App\Modules\Departments\Services\DepartmentTree;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Reports\Actions\RequestExport;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ExportFormat;
use App\Modules\Reports\Enums\ExportStatus;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Reports\Services\ReportBuilder;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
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

    /** A column of the report, with a minus in front for descending. Empty: the report's own order. */
    #[Url(except: '')]
    public string $sort = '';

    public function sortBy(string $name): void
    {
        $this->sort = $this->sort === $name ? '-'.$name : $name;
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if ($property === 'report') {
            $this->sort = '';
        }

        $this->resetPage();
        $this->validate(
            ['from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d', ...(trim($this->from) === '' ? [] : ['after_or_equal:from'])]],
            ['until.after_or_equal' => 'The last day must not be before the first day.'],
        );
    }

    public function export(string $format, RequestExport $request, CompanyContext $context): void
    {
        $this->resetErrorBag();
        abort_unless($this->companyId === null || $context->current()?->id === $this->companyId, 419);
        $request->handle($this->kind(), auth()->user(), $this->companyId, $this->filters(), ExportFormat::tryFrom($format) ?? abort(404));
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
        $query = $reports->query($kind, $user, $this->companyId, $this->filters());
        $sortable = $reports->sortable($query);
        $sorting = [ltrim($this->sort, '-'), str_starts_with($this->sort, '-') ? 'desc' : 'asc'];

        if (isset($sortable[$sorting[0]])) {
            $reports->sort($query, $sortable[$sorting[0]], $sorting[1] === 'desc');
        }

        $rows = $reports->page($query, 25);
        $departments = $this->companyId === null ? collect() : $tree->of($this->companyId);

        if ($this->companyId !== null && ! $rights->allows($user, $this->companyId, CompanyPermission::ViewReports)) {
            $managed = $people->managedDepartments($user, $this->companyId);
            $departments = $departments->filter(fn (array $entry): bool => in_array($entry['department']->id, $managed, true));
        }

        return $this->view([
            'kind' => $kind,
            'access' => $access,
            'kinds' => $access->kinds($user, $this->companyId),
            'columns' => $columns,
            'rows' => $rows,
            'sortable' => $sortable,
            'sorting' => $sorting,
            'cells' => $rows->getCollection()->map(fn (object $row): array => $reports->row($kind, $row, $columns)),
            'departments' => $departments,
            'files' => ReportExport::query()->where('user_id', $user->id)->where('company_id', $this->companyId)->where('created_at', '>', now()->subDays(ReportExport::KEEP_DAYS))->latest('id')->limit(5)->get(),
            'courses' => ! $kind->isAboutCourses() ? collect() : Course::query()->when($this->companyId !== null, fn ($course) => $course
                ->whereIn('id', Enrollment::query()->select('course_id')->where('company_id', $this->companyId)->whereIn('company_member_id', $people->reportable($user, $this->companyId)->select('company_members.id'))))
                ->orderBy('title')->orderBy('id')->pluck('title', 'id'),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.toolbar data-tour="filters">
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
            <x-ui.field name="until" :label="$kind->dateLabel().' until'"><x-ui.input name="until" type="date" wire:model.live="until" data-not-before="from" /></x-ui.field>
        @endif
    </x-ui.toolbar>

    <section data-tour="report" class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-semibold text-navy">{{ $kind->label() }} <span class="text-sm font-normal text-empower-subtle">({{ number_format($rows->total()) }})</span></h2>
            @if ($rows->isNotEmpty())
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Make a file of this report">
                    @foreach (ExportFormat::cases() as $format)<x-ui.button variant="secondary" is-small wire:click="export('{{ $format->value }}')"><x-format-icon :$format class="text-empower-subtle group-data-loading:hidden" />{{ $format->label() }}</x-ui.button>@endforeach
                </div>
            @endif
        </div>
        @error('export')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
        @if ($rows->isEmpty())
            <x-ui.empty-state title="Nothing to show">There is nothing in this report, or the filters leave nothing over.</x-ui.empty-state>
        @else
            <x-ui.table :caption="$kind->label()">
                <x-slot:head>@foreach ($columns as $name => [$title, $type])<x-ui.th :sort="isset($sortable[$name]) ? $name : null" :$sorting @class(['num' => in_array($type, ['number', 'percent'], true)])>{{ $title }}</x-ui.th>@endforeach</x-slot:head>
                @foreach ($cells as $index => $cell)
                    <tr wire:key="{{ $kind->value }}-{{ $rows[$index]->row_id }}">
                        @foreach ($cell as $name => $value)<td @class(['font-medium' => $loop->first, 'num' => in_array($columns[$name][1], ['number', 'percent'], true), 'whitespace-nowrap' => $columns[$name][1] !== 'text', 'break-words' => $columns[$name][1] === 'text'])>{{ match (true) { $value === null => '–', $columns[$name][1] === 'date' => Carbon::parse($value)->format('M j, Y'), $columns[$name][1] === 'time' => Carbon::parse($value)->format('M j, Y H:i'), default => $value } }}</td>@endforeach
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $rows->links() }}
        @endif
    </section>

    @if ($files->isNotEmpty())
        <x-ui.card title="Your files">
            @if ($files->contains('status', ExportStatus::Waiting))<div wire:poll.3s class="hidden"></div>@endif
            <p class="text-sm text-empower-subtle">Only you can open them. They are removed after {{ ReportExport::KEEP_DAYS }} days.</p>
            <ul class="flex flex-col divide-y divide-empower-border text-sm">
                @foreach ($files as $file)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="file-{{ $file->id }}">
                        <span>{{ $file->kind->label() }}, {{ $file->format->label() }}<span class="block text-xs text-empower-subtle">{{ $file->created_at->local()->format('M j, Y H:i') }}@if ($file->rows !== null), {{ number_format($file->rows) }} {{ $file->rows === 1 ? 'row' : 'rows' }}@endif</span></span>
                        @if ($access->canOpen(auth()->user(), $file))
                            <x-ui.button variant="secondary" :href="route('report-file', $file)">Download<span class="sr-only"> {{ $file->kind->label() }}, {{ $file->format->label() }}</span></x-ui.button>
                        @elseif ($file->status === ExportStatus::Waiting)
                            <x-ui.badge tone="info">Being made</x-ui.badge>
                        @elseif ($file->status === ExportStatus::Ready)
                            <x-ui.badge>No longer available</x-ui.badge>
                        @else
                            <x-ui.badge tone="danger">Failed. Please try again.</x-ui.badge>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif
</div>
