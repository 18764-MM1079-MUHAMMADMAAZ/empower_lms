<?php

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Services\PolicyRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** One policy with the people of the practice and their confirmations. One from Empower can only be read. */
new #[Layout('layouts::portal'), Title('Practice policy')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $policyId;

    /** One of the options of the page; anything else shows all. */
    #[Url(except: 'all')]
    public string $show = 'all';

    public function mount(Policy $policy): void
    {
        $this->policyId = $policy->id;
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    #[On('policy-saved')]
    public function refreshPeople(): void {}

    public function render(CompanyContext $context, PolicyRecords $records): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageCourses', $company);
        $policy = Policy::query()->where(fn (Builder $either) => $either->where('owner_company_id', $company->id)->orWhere(fn (Builder $global) => $global->inForceFor($company)))->findOrFail($this->policyId);
        $everyone = fn (): Builder => $company->members()->getQuery()->where('membership_status', MembershipStatus::Active);
        $people = match ($this->show) {
            'waiting' => $records->membersWho($everyone(), $policy, haveConfirmed: false),
            'confirmed' => $records->membersWho($everyone(), $policy, haveConfirmed: true),
            default => $everyone(),
        };
        $people = $people->with('user')->join('users', 'users.id', '=', 'company_members.user_id')->select('company_members.*')->orderBy('users.name')->orderBy('company_members.id')->paginate(25);

        return $this->view([
            'company' => $company,
            'policy' => $policy,
            'current' => $policy->current(),
            'people' => $people,
            'total' => $everyone()->count(),
            'done' => $policy->current_version === null ? 0 : $records->membersWho($everyone(), $policy, haveConfirmed: true)->count(),
            'latest' => $records->latest($policy, $people->pluck('id')->all()),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$policy->title" :description="$policy->owner_company_id === null ? 'A policy from Empower.' : 'A policy of your practice.'">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.policies')" wire:navigate>All policies</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($policy->owner_company_id !== null)
        <livewire:policy-editor :company-id="$company->id" :policy-id="$policy->id" />
    @else
        <x-ui.card data-tour="text" :title="'Version '.$current->number.', published on '.$current->published_at->local()->format('M j, Y')">
            @if ($current->body !== null)<div class="lesson-text max-h-96 overflow-y-auto">{!! $current->body !!}</div>@endif
            @if ($current->file_path !== null)<div><x-ui.button variant="secondary" :href="route('policy-file', $current)" target="_blank">Open the PDF</x-ui.button></div>@endif
        </x-ui.card>
    @endif

    @if ($current !== null)
        <section data-tour="people" class="flex flex-col gap-3">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div><h2 class="text-base font-semibold text-navy">People</h2><p class="text-sm text-empower-subtle">{{ number_format($done) }} of {{ number_format($total) }} have confirmed it</p></div>
                <x-ui.segments label="People to show" property="show" :options="['all' => 'All', 'waiting' => 'Waiting', 'confirmed' => 'Confirmed']" :chosen="in_array($show, ['waiting', 'confirmed'], true) ? $show : 'all'" />
            </div>
            @if ($people->isEmpty())
                <x-ui.empty-state :title="$show === 'waiting' ? 'Everyone has confirmed it' : 'Nobody has confirmed it yet'">{{ $show === 'waiting' ? 'People who join later appear here.' : 'People were asked by email and see it in the LMS.' }}</x-ui.empty-state>
            @else
                <x-ui.table caption="People and their confirmations">
                    <x-slot:head><th scope="col">Person</th><th scope="col">Status</th><th scope="col">Confirmed on</th><th scope="col">Version</th></x-slot:head>
                    @foreach ($people as $member)
                        @php($acceptance = $latest[$member->id] ?? null)
                        @php($counts = $acceptance !== null && $acceptance->version->number >= $policy->needed_version)
                        <tr wire:key="member-{{ $member->id }}">
                            <td><a href="{{ route('company.person', $member) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $member->user->name }}</a></td>
                            <td><x-ui.badge :tone="$counts ? 'success' : 'warning'">{{ $counts ? 'Confirmed' : ($acceptance === null ? 'Waiting' : 'Must confirm again') }}</x-ui.badge></td>
                            <td class="whitespace-nowrap">{{ $acceptance?->accepted_at->local()->format('M j, Y g:i A') ?? '–' }}</td>
                            <td>{{ $acceptance?->version->number ?? '–' }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
                {{ $people->links() }}
            @endif
        </section>
    @endif
</div>
