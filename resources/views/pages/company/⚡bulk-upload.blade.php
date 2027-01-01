<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Actions\UploadStaff;
use App\Modules\Enrollments\Data\PlannedRow;
use App\Modules\Enrollments\Enums\UploadOutcome;
use App\Modules\Enrollments\Services\StaffFileReader;
use App\Modules\Enrollments\Services\UploadPlanner;
use App\Modules\Roles\Services\PartnerTrainingRole;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts::portal'), Title('Upload a list')] class extends Component
{
    use WithFileUploads;

    private const UPLOADS_PER_HOUR = 5;

    private const CHECKS_PER_HOUR = 30;

    #[Locked]
    public int $companyId;

    public mixed $file = null;

    /** @var list<string> course IDs */
    public array $courses = [];

    /** @var list<array{line: int, name: string, email: string, role: string}> what the checked file says */
    #[Locked]
    public array $rows = [];

    public string $notice = '';

    /** A new number gives an empty file field: browsers keep showing the name of a file that is gone. */
    #[Locked]
    public int $round = 0;

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function updatedFile(): void
    {
        $this->reset('rows', 'notice');
        $this->resetErrorBag();
    }

    public function check(StaffFileReader $reader): void
    {
        $this->company();
        $this->reset('rows', 'notice');
        $this->resetErrorBag();
        $upload = $this->file instanceof TemporaryUploadedFile ? $this->file : null;

        if ($upload === null) {
            $this->addError('file', 'Choose a file.');

            return;
        }

        if (! RateLimiter::attempt('bulk-check:'.auth()->id(), self::CHECKS_PER_HOUR, fn (): bool => true, 3600)) {
            rescue(fn () => $upload->delete());
            $this->file = null;
            $this->round++;
            $this->addError('file', 'You have checked many files. Please wait an hour and continue.');

            return;
        }

        try {
            $this->rows = $reader->read($upload);
        } finally {
            // The list holds personal details and is not needed once it is read.
            rescue(fn () => $upload->delete());
            $this->file = null;
            $this->round++;
        }
    }

    public function save(UploadStaff $upload): void
    {
        $company = $this->company();
        $this->notice = '';
        $this->validate(['courses' => ['array', 'max:50'], 'courses.*' => ['integer']], ['courses.max' => 'Choose at most 50 courses at a time.']);
        $limit = 'bulk-upload:'.auth()->id();

        if (RateLimiter::tooManyAttempts($limit, self::UPLOADS_PER_HOUR)) {
            $this->addError('file', 'You have uploaded several lists. Please wait an hour and continue.');

            return;
        }

        $batch = $upload->handle($company, $this->rows, array_map(intval(...), $this->courses), auth()->user());
        RateLimiter::hit($limit, 3600);
        $this->reset('rows', 'courses');
        $this->notice = implode(' ', array_filter([
            $batch->invited > 0 ? trans_choice('{1} 1 invitation is on its way.|[2,*] :count invitations are on their way.', $batch->invited) : null,
            $batch->enrolled > 0 ? trans_choice('{1} 1 enrollment added for people already in your practice.|[2,*] :count enrollments added for people already in your practice.', $batch->enrolled) : null,
        ]));
    }

    public function startOver(): void
    {
        $this->company();
        $this->reset('rows', 'notice');
        $this->resetErrorBag();
    }

    public function template(): StreamedResponse
    {
        $this->company();

        return response()->streamDownload(function (): void {
            echo "Name,Email,Training role\r\nJane Doe,jane.doe@example.com,Provider\r\n";
        }, 'staff-list.csv', ['Content-Type' => 'text/csv']);
    }

    private function company(): Company
    {
        $company = app(CompanyContext::class)->current();

        // The practice was switched in another tab: this page is out of date.
        abort_unless($company instanceof Company && $company->id === $this->companyId, 419);
        $this->authorize('manageMembers', $company);
        $this->authorize('manageEnrollments', $company);

        return $company;
    }

    public function render(UploadPlanner $planner, PartnerTrainingRole $roles): View
    {
        $company = $this->company();
        $available = Course::query()->availableTo($company)->with(['prerequisites' => fn ($required) => $required->availableTo($company)])->orderBy('title')->orderBy('id')->get();
        $chosen = $available->whereIn('id', $this->courses);
        $plan = $this->rows === [] ? collect() : collect($planner->plan($company, $this->rows, $chosen));
        $count = fn (UploadOutcome ...$outcomes): int => $plan->filter(fn (PlannedRow $row): bool => in_array($row->outcome, $outcomes, true))->count();

        return $this->view([
            'available' => $available,
            'missing' => $chosen->flatMap->prerequisites->unique('id')->whereNotIn('id', $this->courses)->pluck('title'),
            'plan' => $plan->sortBy(fn (PlannedRow $row): array => [$row->outcome !== UploadOutcome::Error, $row->line])->values(),
            'errors_found' => $count(UploadOutcome::Error),
            'invited' => $count(UploadOutcome::Invite, UploadOutcome::InviteAgain),
            'enrolled' => $count(UploadOutcome::Enroll),
            'unchanged' => $count(UploadOutcome::Nothing),
            'roles' => collect($roles->choices())->map->label()->join(', ', ' or '),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Upload a list" description="Invite and enroll many people at once from an Excel or CSV file." :back="route('company.enrollments')" back-label="Enrollments">
        <x-slot:actions><x-ui.button variant="secondary" wire:click="template">Download a sample file</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success" title="The list is saved">{{ $notice }} See <a href="{{ route('company.invitations') }}" wire:navigate class="underline">Invitations</a> and <a href="{{ route('company.enrollments') }}" wire:navigate class="underline">Enrollments</a>.</x-ui.alert>
    @endif

    @error('email')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <x-ui.card data-tour="upload-courses" title="1. Courses">
            <p class="text-sm text-empower-subtle">Everyone in the file gets these. Leave them empty to only invite people: your course rules then decide.</p>
            <fieldset class="flex flex-col gap-3">
                <legend class="sr-only">Courses</legend>
                <div class="flex max-h-64 flex-col overflow-y-auto rounded-lg border border-empower-field px-3 py-1 text-sm">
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
            </fieldset>

            @if ($missing->isNotEmpty())
                <x-ui.alert>These must be finished before the courses you chose can be opened: {{ $missing->join(', ') }}. Choose them too, unless people have finished them already.</x-ui.alert>
            @endif
        </x-ui.card>

        <x-ui.card data-tour="upload-file" title="2. File">
            <form wire:submit="check" class="flex flex-col gap-4">
                <p class="text-sm text-empower-subtle">The first row needs the headings <strong>Name</strong>, <strong>Email</strong> and <strong>Training role</strong>. The role is {{ $roles }}.</p>
                <x-ui.field name="file" label="Excel (.xlsx) or CSV file" :hint="'Up to '.StaffFileReader::MAX_PEOPLE.' people and '.(StaffFileReader::MAX_KILOBYTES / 1024).' MB. Nothing is saved yet.'" required><x-ui.input name="file" type="file" wire:model="file" wire:key="file-{{ $round }}" accept=".xlsx,.csv" :data-max-mb="StaffFileReader::MAX_KILOBYTES / 1024" /></x-ui.field>
                <div><x-ui.button type="submit" :variant="$plan->isEmpty() ? 'primary' : 'secondary'" wire:loading.attr="disabled" wire:target="file, check">Check the file</x-ui.button></div>
            </form>
        </x-ui.card>
    </div>

    @if ($plan->isNotEmpty())
        <section class="flex flex-col gap-4">
            <h2 class="text-base font-semibold text-navy">3. What will happen</h2>

            @if ($errors_found > 0)
                <x-ui.alert tone="danger" :title="trans_choice('{1} 1 row needs fixing|[2,*] :count rows need fixing', $errors_found)">Nothing is saved. Correct the file and check it again.</x-ui.alert>
            @else
                <x-ui.alert title="The file is fine">Invitations: {{ $invited }}. People to enroll who are already in your practice: {{ $enrolled }}. No change: {{ $unchanged }}.</x-ui.alert>
            @endif

            <x-ui.table caption="Rows of the file">
                <x-slot:head><th scope="col">Row</th><th scope="col">Person</th><th scope="col">Result</th><th scope="col">Training role</th></x-slot:head>
                @foreach ($plan as $row)
                    <tr wire:key="row-{{ $row->line }}">
                        <td>{{ $row->line }}</td>
                        <td class="break-words">{{ $row->name }}<span class="block text-xs text-empower-subtle">{{ $row->email }}</span></td>
                        <td><x-ui.badge :tone="$row->outcome->tone()">{{ $row->outcome->label() }}</x-ui.badge>@if ($row->note !== '')<span class="mt-1 block text-xs text-empower-subtle">{{ $row->note }}</span>@endif</td>
                        <td>{{ $row->role?->label() }}</td>
                    </tr>
                @endforeach
            </x-ui.table>

            <div class="flex flex-wrap items-center gap-3">
                @if ($errors_found === 0 && $invited + $enrolled > 0)
                    <x-ui.button wire:click="save" wire:loading.attr="disabled" wire:target="save, courses">Send and enroll</x-ui.button>
                    <span class="text-xs text-empower-subtle">Each person gets one email with all of these courses.</span>
                @endif
                <x-ui.button variant="ghost" wire:click="startOver">Start over</x-ui.button>
            </div>
        </section>
    @endif
</div>
