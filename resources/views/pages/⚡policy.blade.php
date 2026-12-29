<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Policies\Actions\AcceptPolicy;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Services\PolicyRecords;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Policy')] class extends Component
{
    #[Locked]
    public int $policyId;

    /** The version on the screen. */
    #[Locked]
    public int $number = 0;

    public bool $isRead = false;

    public function mount(Policy $policy): void
    {
        $this->policyId = $policy->id;
        $this->number = Policy::query()->inForceFor($this->company())->findOrFail($policy->id)->current_version;
    }

    public function acknowledge(AcceptPolicy $accept): void
    {
        $this->resetErrorBag();
        $company = $this->company();
        $this->validate(['isRead' => ['accepted']], ['isRead.accepted' => 'Tick the box first.']);
        $shown = $this->number;
        // After a change in the meantime the page shows the new text, and the box must be ticked again.
        $this->number = Policy::query()->inForceFor($company)->findOrFail($this->policyId)->current_version;
        $this->reset('isRead');
        $accept->handle(auth()->user(), $company, $this->policyId, $shown);
    }

    private function company(): Company
    {
        return app(CompanyContext::class)->current() ?? abort(403);
    }

    public function render(PolicyRecords $records): View
    {
        $company = $this->company();
        $policy = Policy::query()->inForceFor($company)->findOrFail($this->policyId);
        $member = $company->members()->where('user_id', auth()->id())->firstOrFail();

        return $this->view([
            'company' => $company,
            'policy' => $policy,
            'version' => $policy->versions()->where('number', $this->number)->firstOrFail(),
            'isWaiting' => $records->waiting($member, $company)->whereKey($policy->id)->exists(),
            'confirmed' => $records->latest($policy, [$member->id])[$member->id] ?? null,
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$version->title" :description="($policy->owner_company_id === null ? 'From Empower' : 'From '.$company->name).', '.$version->published_at->local()->format('F j, Y')">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('policies')" wire:navigate>All policies</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <x-ui.card data-tour="policy">
        {{-- Cleaned by LessonText when it was saved. --}}
        @if ($version->body !== null)<div class="lesson-text">{!! $version->body !!}</div>@endif
        @if ($version->file_path !== null)
            <iframe src="{{ route('policy-file', $version) }}" title="{{ $version->title }}" class="h-[70vh] w-full rounded-xl border border-empower-border bg-white"></iframe>
            <div><x-ui.button variant="secondary" :href="route('policy-file', $version)" target="_blank">Open in a new tab</x-ui.button></div>
        @endif
    </x-ui.card>

    <x-ui.card data-tour="confirm" role="status">
        @if ($isWaiting)
            <form wire:submit="acknowledge" class="flex flex-col items-start gap-4">
                <x-ui.choice wire:model="isRead" title="I have read and understood this policy" :text="'It is recorded with your name and today\'s date. '.$company->name.' can see it.'" />
                <x-ui.error name="isRead" />
                <x-ui.button type="submit">Confirm</x-ui.button>
            </form>
        @else
            <p class="flex items-center gap-3 text-sm"><x-ui.check is-done /> <span>You confirmed this policy on {{ $confirmed->accepted_at->local()->format('F j, Y') }}.</span></p>
        @endif
    </x-ui.card>
</div>
