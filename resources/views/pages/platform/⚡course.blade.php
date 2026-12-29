<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Actions\ChangeAvailability;
use App\Modules\Courses\Models\Course;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Global course')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $courseId;

    public string $practice = '';

    public string $company = '';

    public string $available = '1';

    public string $from = '';

    public string $until = '';

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
    }

    public function setDefault(bool $isAvailable, ChangeAvailability $availability): void
    {
        $availability->setDefault($this->course(), $isAvailable, auth()->user());
    }

    public function saveException(ChangeAvailability $availability): void
    {
        $course = $this->course();
        $this->validate([
            'company' => ['required', 'integer', 'exists:companies,id'],
            'available' => ['required', 'in:0,1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', ...($this->from === '' ? [] : ['after_or_equal:from'])],
        ], ['company.*' => 'Choose a practice.', 'until.after_or_equal' => 'The last day must not be before the first day.']);

        $availability->setFor($course, Company::query()->findOrFail((int) $this->company), $this->available === '1', $this->from ?: null, $this->until ?: null, auth()->user());
        $this->reset('practice', 'company', 'available', 'from', 'until');
    }

    public function removeException(int $companyId, ChangeAvailability $availability): void
    {
        $availability->clearFor($this->course(), Company::query()->findOrFail($companyId), auth()->user());
    }

    private function course(): Course
    {
        abort_unless(app(PlatformAccess::class)->isAdmin(auth()->user()), 404);

        return Course::query()->whereNull('owner_company_id')->findOrFail($this->courseId);
    }

    public function render(): View
    {
        $course = $this->course();
        $term = '%'.addcslashes(trim($this->practice), '%_\\').'%';

        return $this->view([
            'course' => $course,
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

    <livewire:course-editor :course-id="$course->id" />
    <livewire:course-content :course-id="$course->id" />

    <x-ui.card data-tour="offer" title="Who can use it">
        <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
            <p>{{ $course->is_available_by_default ? 'Every practice, except as listed below.' : 'Only the practices listed below as available.' }}</p>
            @if ($course->is_available_by_default)
                <x-ui.button variant="secondary" wire:click="setDefault(false)" wire:confirm="Offer this course only to selected practices? All others lose it at once.">Only selected practices</x-ui.button>
            @else
                <x-ui.button variant="secondary" wire:click="setDefault(true)" wire:confirm="Offer this course to every practice?">Every practice</x-ui.button>
            @endif
        </div>

        @if ($settings->isNotEmpty())
            <x-ui.table caption="Practices with their own setting">
                <x-slot:head><th scope="col">Practice</th><th scope="col">Available</th><th scope="col">From</th><th scope="col">Until</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
                @foreach ($settings as $setting)
                    <tr wire:key="setting-{{ $setting->id }}">
                        <td>{{ $setting->company->name }}<span class="block text-xs text-empower-subtle">{{ $setting->company->partner->label() }} {{ $setting->company->external_practice_id }}</span></td>
                        <td><x-ui.badge :tone="$setting->is_available ? 'success' : 'danger'">{{ $setting->is_available ? 'Yes' : 'No' }}</x-ui.badge></td>
                        <td class="whitespace-nowrap">{{ $setting->available_from?->format('M j, Y') ?? '–' }}</td>
                        <td class="whitespace-nowrap">{{ $setting->available_until?->format('M j, Y') ?? '–' }}</td>
                        <td class="text-right"><x-ui.button variant="ghost" wire:click="removeException({{ $setting->company_id }})">Remove<span class="sr-only"> {{ $setting->company->name }}</span></x-ui.button></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $settings->links() }}
        @endif

        <form wire:submit="saveException" class="flex flex-col gap-4">
            <div class="grid items-start gap-4 md:grid-cols-2">
                <x-ui.field name="practice" label="Find a practice" hint="Name or practice ID"><x-ui.input name="practice" type="search" wire:model.live.debounce.300ms="practice" autocomplete="off" /></x-ui.field>
                <x-ui.field name="company" label="Practice" required>
                    <x-ui.select name="company" wire:model="company">
                        <option value="">{{ $companies->isEmpty() ? 'Search first' : 'Choose a practice' }}</option>
                        @foreach ($companies as $option)
                            <option value="{{ $option->id }}">{{ $option->name }} ({{ $option->partner->label() }} {{ $option->external_practice_id }})</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            </div>
            <div class="grid items-start gap-4 md:grid-cols-3">
                <x-ui.field name="available" label="Can use the course">
                    <x-ui.select name="available" wire:model.live="available"><option value="1">Yes</option><option value="0">No</option></x-ui.select>
                </x-ui.field>
                @if ($available === '1')
                    <x-ui.field name="from" label="First day" hint="Empty: at once"><x-ui.input name="from" type="date" wire:model="from" /></x-ui.field>
                    <x-ui.field name="until" label="Last day" hint="Empty: no end"><x-ui.input name="until" type="date" wire:model="until" /></x-ui.field>
                @endif
            </div>
            <div><x-ui.button type="submit" variant="secondary">Save for this practice</x-ui.button></div>
        </form>
    </x-ui.card>
</div>
