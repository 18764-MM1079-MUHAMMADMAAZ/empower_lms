<?php

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Global course rules')] class extends Component
{
    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Rules), 404);

        return $this->view(['withoutState' => Company::query()->where('status', CompanyStatus::Active)->whereNull('state_code')->count()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Global course rules" description="Rules enroll people by themselves, now and when they join later. They only add courses and never take one away. A practice can leave out a course.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'rule' })">New rule</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($withoutState > 0)
        <x-ui.alert tone="warning">{{ trans_choice('{1} The state of 1 practice is not known.|[2,*] The state of :count practices is not known.', $withoutState) }} Rules for a single state do not reach them.</x-ui.alert>
    @endif

    <livewire:assignment-rules />
</div>
