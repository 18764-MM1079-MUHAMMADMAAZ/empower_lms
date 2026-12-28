<?php

use App\Modules\Integrations\Marketplace\Actions\StartProvisioning;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Account setups')] class extends Component
{
    use WithPagination;

    public function retry(int $requestId, StartProvisioning $provisioning): void
    {
        $provisioning->retry(ProvisioningRequest::query()->findOrFail($requestId), auth()->user());
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        return $this->view(['requests' => ProvisioningRequest::query()
            ->whereIn('status', [ProvisioningStatus::Failed, ProvisioningStatus::Pending])
            ->latest('id')->paginate(25)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Account setups" description="People who tried to join and whose setup is waiting or could not be finished." />

    @if ($requests->isEmpty())
        <x-ui.empty-state title="Nothing to do">Every account setup has been finished.</x-ui.empty-state>
    @else
        <x-ui.table caption="Account setups">
            <x-slot:head><th scope="col">Person</th><th scope="col">Practice</th><th scope="col">Status</th><th scope="col">Last problem</th><th scope="col">Tries</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
            @foreach ($requests as $request)
                <tr wire:key="{{ $request->id }}">
                    <td>{{ $request->claims['name'] }}<span class="block text-xs text-empower-muted">{{ $request->claims['email'] }}</span></td>
                    <td>{{ $request->claims['practice']['name'] }}<span class="block text-xs text-empower-muted">{{ $request->partner->label() }} {{ $request->external_practice_id }}</span></td>
                    <td><x-ui.badge :tone="$request->status === ProvisioningStatus::Failed ? 'danger' : 'warning'">{{ $request->status === ProvisioningStatus::Failed ? 'Failed' : 'Waiting' }}</x-ui.badge></td>
                    <td>{{ str($request->last_error ?? '—')->replace('_', ' ') }}</td>
                    <td>{{ $request->attempts }}</td>
                    <td>
                        @if ($request->status === ProvisioningStatus::Failed)
                            <x-ui.button variant="secondary" wire:click="retry({{ $request->id }})">Try again</x-ui.button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $requests->links() }}
    @endif
</div>
