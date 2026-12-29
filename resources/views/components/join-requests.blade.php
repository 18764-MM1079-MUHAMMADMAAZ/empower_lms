@props(['requests', 'showCompany' => false])

{{-- The page around it needs approve(id) and decline(id), which must check access themselves. --}}
<x-ui.table caption="Requests to join">
    <x-slot:head><th scope="col">Person</th>@if ($showCompany)<th scope="col">Practice</th>@endif<th scope="col">Training role</th><th scope="col">Asked on</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($requests as $request)
        <tr wire:key="request-{{ $request->id }}">
            <td>{{ $request->name }}<span class="block text-xs text-empower-subtle">{{ $request->email }}</span></td>
            @if ($showCompany)
                <td>{{ $request->company->name }}</td>
            @endif
            <td>{{ $request->trainingRole->name }}</td>
            <td class="whitespace-nowrap">{{ $request->requested_at->local()->format('M j, Y') }}</td>
            <td>
                <div class="flex flex-wrap justify-end gap-2">
                    <x-ui.button wire:click="approve({{ $request->id }})">Approve</x-ui.button>
                    <x-ui.button variant="secondary" wire:click="decline({{ $request->id }})" wire:confirm.danger="Decline the request of {{ $request->name }}?">Decline</x-ui.button>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>
