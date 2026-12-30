<?php

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeAvailability;
use App\Modules\Courses\Data\PracticeCourse;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\CompanyCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\PracticeCourses;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Practice')] class extends Component
{
    use TrimsInput;

    #[Locked]
    public int $companyId;

    /** One of the options of the page; anything else shows all. */
    #[Url(except: 'all')]
    public string $show = 'all';

    /** The course whose days are open in the dialog. */
    #[Locked]
    public ?int $editing = null;

    public string $from = '';

    public string $until = '';

    public string $notice = '';

    public function mount(Company $company): void
    {
        $this->companyId = $company->id;
    }

    public function updatedShow(): void
    {
        $this->notice = '';
    }

    public function assign(int $courseId, bool $isAssigned, ChangeAvailability $availability): void
    {
        $company = $this->company();
        $course = $this->course($courseId);
        $availability->assign($course, $company, $isAssigned, auth()->user());
        $this->notice = $isAssigned ? "“{$course->title}” is assigned to this practice." : "“{$course->title}” is taken away from this practice.";
    }

    public function editDays(int $courseId): void
    {
        $company = $this->company();
        $setting = CompanyCourse::query()->where('company_id', $company->id)->where('course_id', $this->course($courseId)->id)->first();
        $this->editing = $courseId;
        [$this->from, $this->until] = [$setting?->available_from?->toDateString() ?? '', $setting?->available_until?->toDateString() ?? ''];
        $this->dispatch('open-modal', name: 'days');
    }

    public function saveDays(ChangeAvailability $availability): void
    {
        $company = $this->company();
        $course = $this->course($this->editing ?? 0);
        $this->trimInput('from', 'until');
        $this->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', ...($this->from === '' ? [] : ['after_or_equal:from'])],
        ], ['until.after_or_equal' => 'The last day must not be before the first day.']);

        $this->from === '' && $this->until === ''
            ? $availability->assign($course, $company, true, auth()->user())
            : $availability->setFor($course, $company, true, $this->from ?: null, $this->until ?: null, auth()->user());
        $this->notice = "The days of “{$course->title}” are saved.";
        $this->reset('editing', 'from', 'until');
        $this->dispatch('close-modal', name: 'days');
    }

    /** Every action starts here. */
    private function company(): Company
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Companies), 404);
        $this->notice = '';
        $this->resetErrorBag();

        return Company::query()->findOrFail($this->companyId);
    }

    private function course(int $id): Course
    {
        return Course::query()->whereNull('owner_company_id')->where('status', '!=', CourseStatus::Archived)->findOrFail($id);
    }

    public function render(PlatformAccess $platform, PracticeCourses $practiceCourses): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Companies), 404);

        $company = Company::query()->withCount('members')->withExists(['entitlements as has_training' => fn ($entitlement) => $entitlement->effective()])->findOrFail($this->companyId);
        $all = $practiceCourses->of($company);

        return $this->view([
            'company' => $company,
            'seesReports' => $platform->allows(auth()->user(), PlatformPermission::Reports),
            'seesCourses' => $platform->allows(auth()->user(), PlatformPermission::Courses),
            'all' => $all,
            'courses' => match ($this->show) {
                'assigned' => $all->filter(fn (PracticeCourse $row): bool => $row->isAssigned),
                'open' => $all->reject(fn (PracticeCourse $row): bool => $row->isAssigned),
                default => $all,
            },
            'assigned' => $all->filter(fn (PracticeCourse $row): bool => $row->isAssigned)->count(),
            'own' => Course::query()->with('category')->where('owner_company_id', $company->id)->orderBy('title')->orderBy('id')->get(),
            'edited' => $all->first(fn (PracticeCourse $row): bool => $row->course->id === $this->editing)?->course,
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$company->name" description="The practice and the courses that Empower has assigned to it.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.companies')" wire:navigate>All companies</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <x-ui.card data-tour="facts">
        <dl class="grid grid-cols-2 gap-x-8 gap-y-4 text-sm lg:grid-cols-5">
            <div class="flex flex-col gap-1"><dt class="text-xs text-empower-subtle">Practice ID</dt><dd class="font-medium">@if ($company->external_practice_id === null)<x-ui.badge tone="warning">Not linked yet</x-ui.badge>@else{{ $company->partner->label() }} {{ $company->external_practice_id }}@endif</dd></div>
            <div class="flex flex-col gap-1"><dt class="text-xs text-empower-subtle">State</dt><dd class="font-medium">{{ $company->state_code ?? 'Not known' }}</dd></div>
            <div class="flex flex-col gap-1"><dt class="text-xs text-empower-subtle">People</dt><dd class="font-medium">@if ($company->members_count > 0)<x-platform-link :href="$seesReports ? route('platform.reports', ['practice' => $company->name]) : null">{{ number_format($company->members_count) }}<span class="sr-only"> people</span></x-platform-link>@else 0 @endif</dd></div>
            <div class="flex flex-col items-start gap-1"><dt class="text-xs text-empower-subtle">Training package</dt><dd><x-ui.badge :tone="$company->has_training ? 'success' : 'neutral'">{{ $company->has_training ? 'Active' : 'None' }}</x-ui.badge></dd></div>
            <div class="flex flex-col items-start gap-1"><dt class="text-xs text-empower-subtle">Status</dt><dd><x-ui.badge :tone="$company->status === CompanyStatus::Active ? 'success' : 'danger'">{{ $company->status === CompanyStatus::Active ? 'Active' : 'Suspended' }}</x-ui.badge></dd></div>
        </dl>
        @if (! $company->has_training)
            <p class="border-t border-empower-border pt-4 text-sm text-empower-subtle">You can assign courses now. People can open them once the practice has a training package.</p>
        @endif
    </x-ui.card>

    <section class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><h2 class="text-base font-semibold text-navy">Courses from Empower</h2><p class="text-sm text-empower-subtle">{{ $assigned }} of {{ $all->count() }} assigned</p></div>
            <x-ui.segments data-tour="show" label="Courses to show" property="show" :options="['all' => 'All', 'assigned' => 'Assigned', 'open' => 'Not assigned']" :chosen="in_array($show, ['assigned', 'open'], true) ? $show : 'all'" />
        </div>

        <div role="status">@if ($notice !== '')<x-ui.alert tone="success">{{ $notice }}</x-ui.alert>@endif</div>

        @if ($courses->isEmpty())
            <x-ui.empty-state :title="$all->isEmpty() ? 'No global courses yet' : ($show === 'assigned' ? 'No course is assigned' : 'Every course is assigned')">{{ $all->isEmpty() ? 'Create one under Global courses, then assign it here.' : ($show === 'assigned' ? 'Show all courses and assign the first one.' : 'There is nothing left to assign to this practice.') }}</x-ui.empty-state>
        @else
            <x-ui.table caption="Courses from Empower">
                <x-slot:head><x-ui.th>Course</x-ui.th><x-ui.th>For this practice</x-ui.th><x-ui.th class="num">Learning</x-ui.th><x-ui.th class="num">Finished</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></x-slot:head>
                @foreach ($courses as $row)
                    @php([$tone, $text] = $row->badge())
                    <tr wire:key="course-{{ $row->course->id }}">
                        <td><x-platform-link :href="$seesCourses ? route('platform.course', $row->course) : null" class="font-medium">{{ $row->course->title }}</x-platform-link>
                            <span class="block text-xs text-empower-subtle">{{ $row->course->category?->name ?? 'No category' }}@if ($row->course->status === CourseStatus::Draft) · Draft, not visible to practices yet @endif</span></td>
                        <td><x-ui.badge :$tone>{{ $text }}</x-ui.badge><span class="mt-1 block text-xs text-empower-subtle">{{ $row->reason() }}</span></td>
                        <td class="num">{{ number_format($row->learning) }}</td>
                        <td class="num">{{ number_format($row->finished) }}</td>
                        <td>
                            <div class="flex justify-end gap-2">
                                @if ($row->isAssigned)
                                    <x-ui.button variant="ghost" wire:click="editDays({{ $row->course->id }})">Days<span class="sr-only"> of {{ $row->course->title }}</span></x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="assign({{ $row->course->id }}, false)" wire:confirm.danger="Take “{{ $row->course->title }}” away from {{ $company->name }}? {{ $row->learning > 0 ? $row->learning.' '.Str::plural('person', $row->learning).' cannot open it any more. ' : '' }}Training records are kept.">Take away<span class="sr-only"> {{ $row->course->title }}</span></x-ui.button>
                                @else
                                    <x-ui.button variant="secondary" is-small wire:click="assign({{ $row->course->id }}, true)">Assign<span class="sr-only"> {{ $row->course->title }}</span></x-ui.button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </section>

    <livewire:practice-logo :company-id="$company->id" />

    @if ($own->isNotEmpty())
        <section class="flex flex-col gap-3">
            <div><h2 class="text-base font-semibold text-navy">The practice's own courses</h2><p class="text-sm text-empower-subtle">Made by its Practice Admins, who also manage them.</p></div>
            <x-ui.table caption="The practice's own courses" data-tour="own">
                <x-slot:head><x-ui.th>Course</x-ui.th><x-ui.th>Category</x-ui.th><x-ui.th>Status</x-ui.th></x-slot:head>
                @foreach ($own as $course)
                    <tr wire:key="own-{{ $course->id }}"><td class="font-medium">{{ $course->title }}</td><td>{{ $course->category?->name ?? '–' }}</td><td><x-ui.badge :tone="$course->status->tone()">{{ $course->status->label() }}</x-ui.badge></td></tr>
                @endforeach
            </x-ui.table>
        </section>
    @endif

    <x-ui.modal name="days" title="Days for this practice" submit="saveDays">
        <p>{{ $edited?->title }}</p>
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <x-ui.field name="from" label="First day" hint="Empty: at once"><x-ui.input name="from" type="date" wire:model="from" /></x-ui.field>
            <x-ui.field name="until" label="Last day" hint="Empty: no end"><x-ui.input name="until" type="date" wire:model="until" data-not-before="from" /></x-ui.field>
        </div>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'days' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Save days</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
