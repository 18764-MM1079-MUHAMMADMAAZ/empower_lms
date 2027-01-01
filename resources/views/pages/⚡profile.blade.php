<?php

use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Services\PortalNavigation;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** What the LMS knows about oneself. The name and email come from the Marketplace and cannot be changed here. */
new #[Layout('layouts::portal'), Title('Profile')] class extends Component
{
    public function render(PortalNavigation $navigation): View
    {
        return $this->view([
            'user' => auth()->user(),
            'start' => $navigation->start(auth()->user()),
            'memberships' => CompanyMember::query()->with(['company', 'trainingRole'])->where('user_id', auth()->id())->get()->sortBy('company.name'),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Profile" :back="$start[0]" :back-label="$start[1]" />

    <div class="grid items-start gap-6 xl:grid-cols-2">
        <x-ui.card data-tour="about" title="About you">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div class="min-w-0"><dt class="text-empower-subtle">Name</dt><dd class="pt-1 font-medium break-words">{{ $user->name }}</dd></div>
                <div class="min-w-0"><dt class="text-empower-subtle">Email</dt><dd class="pt-1 font-medium break-words">{{ $user->email }}</dd></div>
            </dl>
            <p class="text-sm text-empower-subtle">Your name and email come from your Empower Marketplace account. After you change them there, the LMS takes them over the next time you sign in. Certificates keep the name they were issued with.</p>
        </x-ui.card>

        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">Your practices</h2>
            @if ($memberships->isEmpty())
                <x-ui.empty-state title="No practice yet">You are not a member of a practice.</x-ui.empty-state>
            @else
                <x-ui.table caption="Your practices">
                    <x-slot:head><th scope="col">Practice</th><th scope="col">Training role</th><th scope="col">Since</th><th scope="col">Status</th></x-slot:head>
                    @foreach ($memberships as $membership)
                        <tr wire:key="membership-{{ $membership->id }}">
                            <td class="font-medium">{{ $membership->company->name }}</td>
                            <td>{{ $membership->trainingRole->name }}</td>
                            <td class="whitespace-nowrap">{{ $membership->joined_at?->local()->format('M j, Y') ?? '–' }}</td>
                            <td><x-ui.badge :tone="$membership->isActive() ? 'success' : 'warning'">{{ $membership->isActive() ? 'Active' : 'Suspended' }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </section>
    </div>
</div>
