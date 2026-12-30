<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Data\CourseDates;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Actions\ManageRules;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Services\RulePreview;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Models\TrainingRole;
use App\Support\LocalTime;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** The rules of the open practice, or those of Empower when no company is given. */
new class extends Component
{
    use TrimsInput, WithPagination;

    private const FORM = ['ruleEffect', 'role', 'partner', 'state', 'courses', 'from', 'until', 'dueDays'];

    #[Locked]
    public ?int $companyId = null;

    /** Not "effect": Livewire keeps that name for itself in the browser. */
    public string $ruleEffect = 'assign';

    public string $role = '';

    public string $partner = '';

    public string $state = '';

    /** @var list<string> course IDs */
    public array $courses = [];

    public string $from = '';

    public string $until = '';

    public string $dueDays = '';

    /** @var array{people: int, enrollments: int, practices: int, names: list<string>, isPartial: bool}|null what the form as it is would do */
    #[Locked]
    public ?array $preview = null;

    public string $notice = '';

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], self::FORM, true)) {
            $this->preview = null;
        }
    }

    public function check(ManageRules $manage, RulePreview $preview): void
    {
        $this->authorizeScope();
        $this->preview = null;
        $this->notice = '';
        $drafts = $manage->draft($this->companyId, $this->conditions(), array_map(intval(...), $this->courses), auth()->user());
        $this->preview = $this->ruleEffect === 'assign' ? $preview->for($drafts) : ['people' => 0, 'enrollments' => 0, 'practices' => 0, 'names' => [], 'isPartial' => false];
    }

    public function save(ManageRules $manage): void
    {
        $this->authorizeScope();

        // Nobody saves a rule without having seen whom it reaches.
        if ($this->preview === null) {
            $this->check($manage, app(RulePreview::class));

            return;
        }

        $manage->create($this->companyId, $this->conditions(), array_map(intval(...), $this->courses), auth()->user());
        $this->reset([...self::FORM, 'preview']);
        $this->resetPage();
        $this->dispatch('close-modal', name: 'rule');
        $this->notice = 'Saved. People are enrolled within a few minutes, or from the first day you chose.';
    }

    public function turn(int $ruleId, bool $isOn, ManageRules $manage): void
    {
        $this->authorizeScope();
        $this->resetErrorBag();
        $manage->turn(CourseAssignmentRule::query()->where('company_id', $this->companyId)->findOrFail($ruleId), $isOn, auth()->user());
        $this->preview = null;
        $this->notice = $isOn ? 'The rule is on.' : 'The rule is off. Nobody loses a course.';
    }

    /** @return array{partner: string|null, state_code: string|null, training_role_id: int|null, effect: RuleEffect, effective_from: string|null, effective_until: string|null, due_days: int|null} */
    private function conditions(): array
    {
        $this->trimInput('role', 'partner', 'state', 'from', 'until', 'dueDays');
        $this->validate([
            'ruleEffect' => ['required', Rule::enum(RuleEffect::class)],
            'role' => ['nullable', 'integer'],
            'partner' => ['nullable', Rule::enum(MarketplacePartner::class)],
            'state' => ['nullable', Rule::in(array_keys(config('states')))],
            'courses' => ['required', 'array', 'max:50'],
            'courses.*' => ['integer'],
            'dueDays' => ['nullable', 'integer', 'between:1,'.CourseDates::MAX_DUE_DAYS],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::today(), ...($this->from === '' ? [] : ['after_or_equal:from'])],
        ], [
            'courses.required' => 'Choose at least one course.',
            'courses.max' => 'Choose at most 50 courses at a time.',
            'courses.*' => 'Choose courses from the list.',
            'dueDays.*' => 'Enter 1 to '.CourseDates::MAX_DUE_DAYS.' days, or leave it empty.',
            'until.after_or_equal' => 'The last day must not be before today or the first day.',
        ]);

        return [
            'partner' => $this->partner ?: null,
            'state_code' => $this->state ?: null,
            'training_role_id' => $this->role === '' ? null : (int) $this->role,
            'effect' => RuleEffect::from($this->ruleEffect),
            'effective_from' => $this->from ?: null,
            'effective_until' => $this->until ?: null,
            'due_days' => $this->dueDays === '' || $this->ruleEffect !== 'assign' ? null : (int) $this->dueDays,
        ];
    }

    private function authorizeScope(): void
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Rules), 404);
    }

    public function render(ManageRules $manage): View
    {
        $this->authorizeScope();

        return $this->view([
            'roles' => TrainingRole::query()->where('is_active', true)->orderBy('name')->get(),
            'choices' => $manage->courses($this->companyId)->orderBy('title')->orderBy('id')->get(),
            'rules' => CourseAssignmentRule::query()->with(['course', 'trainingRole'])->where('company_id', $this->companyId)
                ->orderByDesc('is_active')->latest('id')->paginate(25),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    <section data-tour="rules" class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">{{ $companyId === null ? 'Rules' : 'Rules of your practice' }}</h2>
        @if ($rules->isEmpty())
            <x-ui.empty-state title="No rules yet">Without rules, people are enrolled by hand.</x-ui.empty-state>
        @else
            <x-ui.table caption="Rules">
                <x-slot:head><th scope="col">Who</th><th scope="col">Course</th><th scope="col">Dates</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
                @foreach ($rules as $rule)
                    <tr wire:key="rule-{{ $rule->id }}">
                        <td>{{ $rule->trainingRole?->name ?? 'Everyone' }}@if ($rule->state_code !== null || $rule->partner !== null)<span class="block text-xs text-empower-subtle">{{ collect([$rule->state_code === null ? null : config("states.{$rule->state_code}"), $rule->partner?->label()])->filter()->join(', ') }}</span>@endif</td>
                        <td>{{ $rule->course->title }}@if ($rule->effect === RuleEffect::Exclude)<span class="block text-xs text-empower-subtle">Not enrolled automatically</span>@elseif ($rule->due_days !== null)<span class="block text-xs text-empower-subtle">Due after {{ trans_choice('{1} 1 day|[2,*] :count days', $rule->due_days) }}</span>@endif</td>
                        <td class="whitespace-nowrap">{{ $rule->effective_from?->format('M j, Y') ?? 'At once' }} to {{ $rule->effective_until?->format('M j, Y') ?? 'no end' }}</td>
                        <td><x-ui.badge :tone="$rule->is_active ? 'success' : 'neutral'">{{ $rule->is_active ? 'On' : 'Off' }}</x-ui.badge></td>
                        <td class="text-right"><x-ui.button variant="ghost" wire:click="turn({{ $rule->id }}, {{ $rule->is_active ? 'false' : 'true' }})" wire:confirm="{{ $rule->is_active ? 'Turn this rule off? Nobody loses a course.' : 'Turn this rule on? People it reaches are enrolled within a few minutes and get an email.' }}">{{ $rule->is_active ? 'Turn off' : 'Turn on' }}<span class="sr-only"> the rule for {{ $rule->course->title }}</span></x-ui.button></td>
                    </tr>
                @endforeach
            </x-ui.table>
            {{ $rules->links() }}
        @endif
    </section>

    <x-ui.modal name="rule" title="New rule" submit="save" isWide>
        <div class="grid items-start gap-4 md:grid-cols-3">
            @if ($companyId !== null)
                <x-ui.field name="ruleEffect" label="What it does">
                    <x-ui.select name="ruleEffect" wire:model.live="ruleEffect">
                        @foreach (RuleEffect::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
            @endif
            <x-ui.field name="role" label="Training role">
                <x-ui.select name="role" wire:model.live="role">
                    <option value="">Everyone</option>
                    @foreach ($roles as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
            @if ($companyId === null)
                <x-ui.field name="state" label="State of the practice">
                    <x-ui.select name="state" wire:model.live="state">
                        <option value="">Every state</option>
                        @foreach (config('states') as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field name="partner" label="Partner">
                    <x-ui.select name="partner" wire:model.live="partner">
                        <option value="">Every partner</option>
                        @foreach (MarketplacePartner::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
            @endif
        </div>

        <fieldset class="flex min-w-0 flex-col gap-2">
            <legend class="mb-2 text-sm font-medium">Courses</legend>
            <div class="flex max-h-64 max-w-2xl flex-col overflow-y-auto rounded-lg border border-empower-field px-3 py-1 text-sm">
                @forelse ($choices as $course)
                    <label class="flex items-center gap-3 py-1.5" wire:key="choice-{{ $course->id }}">
                        <input type="checkbox" value="{{ $course->id }}" wire:model.live="courses" class="size-4 shrink-0 accent-navy">
                        <span class="min-w-0 break-words">{{ $course->title }}@if ($course->status->value === 'draft') <span class="text-xs text-empower-subtle">(draft: counts once it is published)</span>@endif</span>
                    </label>
                @empty
                    <p class="py-1.5 text-empower-subtle">There are no courses yet.</p>
                @endforelse
            </div>
            <x-ui.error name="courses" />
        </fieldset>

        <div class="grid items-start gap-4 md:grid-cols-3">
            <x-ui.field name="from" label="First day" hint="Empty: at once"><x-ui.input name="from" type="date" wire:model.live="from" /></x-ui.field>
            <x-ui.field name="until" label="Last day" hint="Empty: no end"><x-ui.input name="until" type="date" wire:model.live="until" data-not-before="from" /></x-ui.field>
            @if ($ruleEffect === 'assign')<x-ui.field name="dueDays" label="Days to finish" hint="Empty: the time that the course itself gives."><x-ui.input name="dueDays" type="number" min="1" :max="CourseDates::MAX_DUE_DAYS" wire:model.live.debounce.300ms="dueDays" /></x-ui.field>@endif
        </div>

        @if ($preview !== null)
            <x-ui.alert title="What this rule does">
                @if ($ruleEffect === 'exclude')
                    These courses are no longer given automatically to the people you chose. Nobody loses a course they already have.
                @elseif ($preview['people'] === 0)
                    Nobody is enrolled right now. It counts for people who join or change role later.
                @else
                    {{ $preview['isPartial'] ? 'At least ' : '' }}{{ trans_choice('{1} 1 person gets|[2,*] :count people get', $preview['people']) }} {{ trans_choice('{1} 1 new enrollment|[2,*] :count new enrollments', $preview['enrollments']) }}{{ $companyId === null ? ' '.trans_choice('{1} in 1 practice|[2,*] in :count practices', $preview['practices']) : '' }}{{ $from === '' ? '' : ' from '.\Illuminate\Support\Carbon::parse($from)->format('M j, Y') }}:
                    {{ implode(', ', $preview['names']) }}{{ $preview['people'] > count($preview['names']) ? ' and others' : '' }}. Each person gets one email.
                @endif
            </x-ui.alert>
        @endif
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'rule' })">Cancel</x-ui.button>
            <x-ui.button type="submit">{{ $preview === null ? 'Preview' : 'Save rule' }}</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
