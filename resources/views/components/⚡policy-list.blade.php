<?php

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Policies\Actions\ManagePolicy;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Services\PolicyRecords;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** The policies of the open practice with those from Empower, or all policies of Empower when no company is given. */
new class extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $companyId = null;

    public string $title = '';

    public function create(ManagePolicy $manage): void
    {
        $this->authorizeScope();
        $this->validate(['title' => ['required', 'string', 'max:255']]);
        $this->redirectRoute($this->companyId === null ? 'platform.policy' : 'company.policy', $manage->create($this->companyId, $this->title, auth()->user()), navigate: true);
    }

    private function authorizeScope(): void
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Policies), 404);
    }

    /** @return Builder<CompanyMember> everyone who is asked */
    private function people(): Builder
    {
        return CompanyMember::query()->when($this->companyId !== null, fn (Builder $members) => $members->where('company_members.company_id', $this->companyId))->where('membership_status', MembershipStatus::Active);
    }

    public function render(PolicyRecords $records): View
    {
        $this->authorizeScope();
        $own = Policy::query()->where('owner_company_id', $this->companyId)->orderBy('title')->orderBy('id')->paginate(25);
        $offered = $this->companyId === null ? collect() : Policy::query()->inForceFor(Company::query()->findOrFail($this->companyId))->whereNull('owner_company_id')->orderBy('title')->orderBy('id')->get();

        return $this->view([
            'own' => $own,
            'offered' => $offered,
            'everyone' => $this->people()->count(),
            'confirmed' => $own->getCollection()->concat($offered)->where('status', CourseStatus::Published)->mapWithKeys(fn (Policy $policy): array => [$policy->id => $records->membersWho($this->people(), $policy, haveConfirmed: true)->count()]),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    @foreach (array_filter([$companyId === null ? 'Policies' : "Your practice's policies" => $own, 'From Empower' => $offered->isEmpty() ? null : $offered]) as $heading => $list)
        <section class="flex flex-col gap-3" wire:key="{{ $heading }}">
            <h2 @class(['text-base font-semibold text-navy', 'sr-only' => $companyId === null])>{{ $heading }}</h2>
            @if ($list->isEmpty())
                <x-ui.empty-state title="No policies yet">Add one that {{ $companyId === null ? 'the people of every practice' : 'your people' }} must read and confirm, such as a privacy policy.</x-ui.empty-state>
            @else
                <x-ui.table :caption="$heading">
                    <x-slot:head><th scope="col">Title</th><th scope="col">Version</th><th scope="col">Confirmed</th><th scope="col">Status</th></x-slot:head>
                    @foreach ($list as $policy)
                        <tr wire:key="policy-{{ $policy->id }}">
                            <td><a href="{{ route($companyId === null ? 'platform.policy' : 'company.policy', $policy) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $policy->title }}</a></td>
                            <td>{{ $policy->current_version ?? '–' }}</td>
                            <td>@isset($confirmed[$policy->id]){{ number_format($confirmed[$policy->id]) }} of {{ number_format($everyone) }}@else–@endisset</td>
                            <td><x-ui.badge :tone="$policy->status->tone()">{{ $policy->status->label() }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </section>
    @endforeach
    {{ $own->links() }}

    <x-ui.modal name="policy" title="New policy" submit="create">
        <x-ui.field name="title" label="Title" hint="It starts as a draft. Next you add its text or a PDF." required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'policy' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Create policy</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
