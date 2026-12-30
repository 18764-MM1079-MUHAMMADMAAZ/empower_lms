<?php

use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Modules\Roles\Services\RoleDirectory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Permissions')] class extends Component
{
    public function render(PlatformAccess $platform, RoleDirectory $roles): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        return $this->view(['roles' => $roles->all()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Permissions" description="What can be allowed in a practice, and which roles have it." />

    <x-ui.table caption="Permissions by role">
        <x-slot:head>
            <th scope="col">Permission</th>
            @foreach ($roles as $role)<th scope="col" class="min-w-28 text-center"><a href="{{ route('platform.role', $role->name) }}" wire:navigate class="hover:text-navy hover:underline">{{ $role->label }}</a></th>@endforeach
        </x-slot:head>
        @foreach (CompanyPermission::cases() as $permission)
            <tr wire:key="{{ $permission->value }}">
                <th scope="row" class="min-w-64 font-normal">
                    <span class="font-medium">{{ $permission->label() }}</span> <code class="ml-1 text-xs text-empower-subtle">{{ $permission->value }}</code>
                    <span class="block text-xs text-empower-subtle">{{ $permission->description() }}</span>
                </th>
                @foreach ($roles as $role)<td class="text-center"><x-permission-mark :is-allowed="$role->allows($permission)" class="inline-block" /></td>@endforeach
            </tr>
        @endforeach
    </x-ui.table>

    <p class="max-w-prose text-sm text-empower-subtle">A Super Admin may do all of this in every practice, and opens all Platform pages. A sub-admin has none of this in a practice: they open the <a href="{{ route('platform.sub-admins') }}" wire:navigate class="text-accent-dark underline">Platform pages chosen for them</a>. A Practice Admin may do it only in the practices where they have the role. What a role allows is part of the LMS and cannot be changed here. To give or remove a role, open it.</p>
</div>
