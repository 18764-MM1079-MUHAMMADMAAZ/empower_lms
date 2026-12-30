<?php

use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Roles')] class extends Component
{
    public function render(PlatformAccess $platform, RoleDirectory $roles): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        return $this->view(['roles' => $roles->all(), 'subAdmins' => $roles->subAdmins()->count()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Roles" description="What each role is for, what it allows and who has it.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.permissions')" wire:navigate>Compare permissions</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <x-ui.table caption="Roles">
        <x-slot:head><th scope="col">Role</th><th scope="col">Where</th><th scope="col">Permissions</th><th scope="col" class="num">People</th></x-slot:head>
        @foreach ($roles as $role)
            <tr wire:key="{{ $role->name }}">
                <td class="min-w-64">
                    <a href="{{ route('platform.role', $role->name) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $role->label }}</a>
                    <span class="block max-w-prose text-xs text-empower-subtle">{{ $role->description }}</span>
                </td>
                <td class="whitespace-nowrap">{{ $role->name === RoleDirectory::SUPER_ADMIN ? 'All practices' : 'One practice' }}</td>
                <td class="whitespace-nowrap">{{ $role->permissions === [] ? 'Own training only' : count($role->permissions).' of '.count(CompanyPermission::cases()) }}</td>
                <td class="num">{{ number_format($role->people) }}</td>
            </tr>
            @if ($loop->first)
                <tr wire:key="sub-admin">
                    <td class="min-w-64">
                        <a href="{{ route('platform.sub-admins') }}" wire:navigate class="font-medium text-accent-dark hover:underline">Sub-admin</a>
                        <span class="block max-w-prose text-xs text-empower-subtle">Looks after a part of the Platform pages. Only for Empower staff.</span>
                    </td>
                    <td class="whitespace-nowrap">Platform pages</td>
                    <td class="whitespace-nowrap">Chosen for each person</td>
                    <td class="num">{{ number_format($subAdmins) }}</td>
                </tr>
            @endif
        @endforeach
    </x-ui.table>

    <p class="max-w-prose text-sm text-empower-subtle">People are counted once for each practice. A department manager is not a role: someone is named manager of a department on the Groups page of the practice and then sees the training of its people.</p>
</div>
