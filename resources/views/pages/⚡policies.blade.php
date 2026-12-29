<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Services\PolicyRecords;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Policies')] class extends Component
{
    public function render(CompanyContext $context, PolicyRecords $records): View
    {
        $company = $context->current() ?? abort(403);
        $member = $company->members()->where('user_id', auth()->id())->firstOrFail();
        $waiting = $records->waiting($member, $company)->pluck('id');
        $policies = Policy::query()->inForceFor($company)->orderBy('title')->orderBy('id')->get();

        return $this->view([
            'company' => $company,
            'groups' => array_filter(['To read' => $policies->whereIn('id', $waiting), 'Confirmed' => $policies->whereNotIn('id', $waiting)], fn ($group) => $group->isNotEmpty()),
            'dates' => $policies->mapWithKeys(fn (Policy $policy): array => [$policy->id => $records->latest($policy, [$member->id])[$member->id]?->accepted_at ?? null]),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Policies" description="What {{ $company->name }} asks you to read and confirm." />

    @forelse ($groups as $title => $policies)
        <section data-tour="policies" class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">{{ $title }} <span class="text-sm font-normal text-empower-subtle">({{ $policies->count() }})</span></h2>
            <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border">
                @foreach ($policies as $policy)
                    <li wire:key="policy-{{ $policy->id }}" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-3 py-4">
                        <div class="min-w-0">
                            <h3 class="font-medium break-words text-navy">{{ $policy->title }}</h3>
                            <p class="text-sm text-empower-subtle">@if ($title === 'Confirmed')You confirmed it on {{ $dates[$policy->id]->local()->format('M j, Y') }}@elseif ($dates[$policy->id] !== null)Changed since you confirmed it on {{ $dates[$policy->id]->local()->format('M j, Y') }}@else{{ $policy->owner_company_id === null ? 'From Empower' : 'From your practice' }}@endif</p>
                        </div>
                        <x-ui.button :variant="$title === 'To read' ? 'primary' : 'secondary'" :href="route('policy', $policy)" wire:navigate>{{ $title === 'To read' ? 'Read' : 'Open' }}<span class="sr-only"> {{ $policy->title }}</span></x-ui.button>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <x-ui.empty-state title="No policies">When there is something to read and confirm, it appears here.</x-ui.empty-state>
    @endforelse
</div>
