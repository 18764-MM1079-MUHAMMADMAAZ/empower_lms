<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeAvailability;
use App\Modules\Courses\Actions\DeleteCourse;
use App\Modules\Courses\Models\Course;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Global course')] class extends Component
{
    use TrimsInput, WithPagination;

    #[Locked]
    public int $courseId;

    public string $practice = '';

    public string $company = '';

    public string $available = '1';

    public string $from = '';

    public string $until = '';

    public string $notice = '';

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
    }

    /** Another search shows other practices: nobody shall save one that is no longer on the screen. */
    public function updatedPractice(): void
    {
        $this->reset('company');
    }

    /** The title may be new. */
    #[On('course-saved')]
    public function refreshTitle(): void {}

    public function setDefault(bool $isAvailable, ChangeAvailability $availability): void
    {
        $availability->setDefault($this->course(), $isAvailable, auth()->user());
        $this->notice = $isAvailable ? 'Every practice can use this course now.' : 'Only the practices you select can use this course now.';
        $this->dispatch('course-changed');
    }

    public function saveException(ChangeAvailability $availability): void
    {
        $course = $this->course();
        $this->notice = '';
        $this->trimInput('company', 'from', 'until');
        $this->validate([
            'company' => ['required', 'integer', 'exists:companies,id'],
            'available' => ['required', 'in:0,1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', ...($this->from === '' ? [] : ['after_or_equal:from'])],
        ], ['company.*' => 'Choose a practice.', 'until.after_or_equal' => 'The last day must not be before the first day.']);

        $company = Company::query()->findOrFail((int) $this->company);
        $availability->setFor($course, $company, $this->available === '1', $this->from ?: null, $this->until ?: null, auth()->user());
        $this->reset('practice', 'company', 'available', 'from', 'until');
        $this->notice = "The setting for {$company->name} is saved.";
        $this->dispatch('close-modal', name: 'exception');
        $this->dispatch('course-changed');
    }

    public function removeException(int $companyId, ChangeAvailability $availability): void
    {
        $company = Company::query()->findOrFail($companyId);
        $availability->clearFor($this->course(), $company, auth()->user());
        $this->notice = "{$company->name} has no setting of its own any more.";
        $this->dispatch('course-changed');
    }

    public function delete(DeleteCourse $delete): void
    {
        $this->resetErrorBag();
        $delete->handle($this->course(), auth()->user());
        $this->redirectRoute('platform.courses', navigate: true);
    }

    private function course(): Course
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Courses), 404);

        return Course::query()->whereNull('owner_company_id')->findOrFail($this->courseId);
    }

    public function render(DeleteCourse $delete): View
    {
        $course = $this->course();
        $term = '%'.addcslashes(trim($this->practice), '%_\\').'%';

        return $this->view([
            'course' => $course,
            'seesCompanies' => app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Companies),
            'obstacle' => $delete->obstacle($course),
            'settings' => $course->companySettings()->with('company')->latest('id')->paginate(25),
            'companies' => trim($this->practice) === '' ? collect() : Company::query()
                ->where(fn (Builder $match) => $match->where('name', 'like', $term)->orWhere('external_practice_id', 'like', $term))
                ->orderBy('name')->limit(20)->get(),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$course->title" description="A course that Empower offers to practices.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.courses')" wire:navigate>All global courses</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <livewire:course-editor :course-id="$course->id" />
        <livewire:course-image :course-id="$course->id" />
        <livewire:course-content :course-id="$course->id" />

        <x-ui.card id="offer" data-tour="offer" title="Who can use it" class="scroll-mt-22">
            @if ($notice !== '')
                <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
            @endif

            <div role="group" aria-label="Who can use this course" class="grid gap-3 md:grid-cols-2">
                @foreach ([
                    [true, 'Every practice', 'All practices with a training package, also new ones.', 'Offer this course to every practice?'],
                    [false, 'Only selected practices', 'You choose the practices one by one.', 'Offer this course only to selected practices? All others lose it at once.'],
                ] as [$value, $name, $text, $question])
                    @php($isChosen = $course->is_available_by_default === $value)
                    <button type="button" wire:key="offer-{{ (int) $value }}" aria-pressed="{{ $isChosen ? 'true' : 'false' }}" @if (! $isChosen) wire:click="setDefault({{ $value ? 'true' : 'false' }})" data-confirm="{{ $value ? 'Offer to all' : 'Only selected' }}" wire:confirm="{{ $question }}" @endif
                        @class(['flex items-start gap-3 rounded-lg border px-4 py-3 text-left text-sm', $isChosen ? 'border-navy bg-info-soft ring-1 ring-navy' : 'border-empower-field bg-white hover:bg-page'])>
                        <span aria-hidden="true" @class(['mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border', $isChosen ? 'border-navy' : 'border-empower-field'])>@if ($isChosen)<span class="size-2 rounded-full bg-navy"></span>@endif</span>
                        <span><span class="font-medium text-navy">{{ $name }}</span><span class="block text-xs text-empower-subtle">{{ $text }}</span></span>
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-empower-border pt-4">
                <div class="min-w-0"><h3 class="text-sm font-semibold text-navy">{{ $course->is_available_by_default ? 'Exceptions' : 'Selected practices' }}</h3>
                    <p class="text-xs text-empower-subtle">{{ $course->is_available_by_default ? 'Practices that cannot use it, or only for some time.' : 'Only these can use the course.' }}</p></div>
                <x-ui.button variant="secondary" x-on:click="$wire.$set('available', '{{ $course->is_available_by_default ? '0' : '1' }}'); $dispatch('open-modal', { name: 'exception' })">{{ $course->is_available_by_default ? 'Add an exception' : 'Add a practice' }}</x-ui.button>
            </div>

            @if ($settings->isNotEmpty())
                <x-ui.table caption="Practices with their own setting">
                    <x-slot:head><x-ui.th>Practice</x-ui.th><x-ui.th>Available</x-ui.th><x-ui.th>From</x-ui.th><x-ui.th>Until</x-ui.th><x-ui.th><span class="sr-only">Action</span></x-ui.th></x-slot:head>
                    @foreach ($settings as $setting)
                        <tr wire:key="setting-{{ $setting->id }}">
                            <td><x-platform-link :href="$seesCompanies ? route('platform.company', $setting->company_id) : null" class="font-medium">{{ $setting->company->name }}</x-platform-link><span class="block text-xs text-empower-subtle">{{ $setting->company->partner->label() }} {{ $setting->company->external_practice_id }}</span></td>
                            <td><x-ui.badge :tone="$setting->is_available ? 'success' : 'neutral'">{{ $setting->is_available ? 'Yes' : 'No' }}</x-ui.badge></td>
                            <td class="whitespace-nowrap">{{ $setting->available_from?->format('M j, Y') ?? '–' }}</td>
                            <td class="whitespace-nowrap">{{ $setting->available_until?->format('M j, Y') ?? '–' }}</td>
                            <td class="text-right"><x-ui.button variant="ghost" wire:click="removeException({{ $setting->company_id }})">Remove<span class="sr-only"> {{ $setting->company->name }}</span></x-ui.button></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                @if ($settings->hasPages()){{ $settings->links() }}@endif
            @elseif (! $course->is_available_by_default)
                <x-ui.alert tone="warning">No practice can use this course yet. Add the first one.</x-ui.alert>
            @endif
        </x-ui.card>

        <livewire:course-feedback :course-id="$course->id" />

        <x-ui.card class="xl:col-start-1">
            @error('delete')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                <p class="max-w-prose min-w-0 text-sm"><span class="block font-semibold text-navy">Delete this course</span>{{ $obstacle ?? 'Nobody was ever enrolled in it, so it can be deleted.' }}</p>
                @if ($obstacle === null)<x-ui.button variant="secondary" x-on:click="$dispatch('open-modal', { name: 'delete' })">Delete course</x-ui.button>@endif
            </div>
        </x-ui.card>
    </div>

    <x-ui.confirm name="delete" title="Delete this course?" action="delete" confirm-label="Delete course">
        <p>“{{ $course->title }}” is deleted for good, with its lessons, quizzes, files and course rules. This cannot be undone.</p>
    </x-ui.confirm>

    <x-ui.modal name="exception" :title="$course->is_available_by_default ? 'Exception for a practice' : 'Add a practice'" submit="saveException">
        <x-ui.field name="practice" label="Find a practice" hint="Type a part of its name or its practice ID."><x-ui.input name="practice" type="search" wire:model.live.debounce.300ms="practice" autocomplete="off" /></x-ui.field>

        @if ($companies->isNotEmpty())
            <fieldset class="flex flex-col gap-1.5">
                <legend class="mb-1.5 text-sm font-medium">Practice <span class="text-danger" aria-hidden="true">*</span></legend>
                <div class="max-h-52 divide-y divide-empower-border overflow-y-auto rounded-lg border border-empower-field">
                    @foreach ($companies as $option)
                        <div wire:key="practice-{{ $option->id }}" class="px-3 py-2 has-checked:bg-info-soft"><x-ui.choice type="radio" name="company" value="{{ $option->id }}" wire:model="company" :title="$option->name" :text="trim($option->partner->label().' '.$option->external_practice_id)" /></div>
                    @endforeach
                </div>
            </fieldset>
        @elseif (trim($practice) !== '')
            <p class="text-empower-subtle">No practice has this name or ID.</p>
        @endif
        <x-ui.error name="company" />

        <x-ui.field name="available" label="Can use the course">
            <x-ui.select name="available" wire:model.live="available"><option value="1">Yes</option><option value="0">No</option></x-ui.select>
        </x-ui.field>
        @if ($available === '1')
            <div class="grid items-start gap-4 sm:grid-cols-2">
                <x-ui.field name="from" label="First day" hint="Empty: at once"><x-ui.input name="from" type="date" wire:model="from" /></x-ui.field>
                <x-ui.field name="until" label="Last day" hint="Empty: no end"><x-ui.input name="until" type="date" wire:model="until" data-not-before="from" /></x-ui.field>
            </div>
        @endif
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'exception' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Save for this practice</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
