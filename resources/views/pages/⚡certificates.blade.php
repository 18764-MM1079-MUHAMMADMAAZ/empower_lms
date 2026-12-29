<?php

use App\Modules\Certificates\Models\Certificate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** One's own certificates from every practice. They stay when access to a practice has ended. */
new #[Layout('layouts::portal'), Title('My certificates')] class extends Component
{
    use WithPagination;

    public function render(): View
    {
        return $this->view(['certificates' => Certificate::query()->where('user_id', auth()->id())->latest('completed_at')->latest('id')->paginate(25)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My certificates" description="You keep these, whatever happens to your access." />

    @if ($certificates->isEmpty())
        <x-ui.empty-state title="No certificates yet">You get one when you finish a course that gives a certificate.</x-ui.empty-state>
    @else
        <x-ui.table caption="Certificates">
            <x-slot:head><th scope="col">Course</th><th scope="col">Finished</th><th scope="col">Valid until</th><th scope="col">Number</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($certificates as $certificate)
                <tr wire:key="certificate-{{ $certificate->id }}">
                    <td class="font-medium">{{ $certificate->course_title }}<span class="block text-xs font-normal text-empower-subtle">{{ $certificate->company_name }}</span></td>
                    <td class="whitespace-nowrap">{{ $certificate->completed_at->local()->format('M j, Y') }}</td>
                    <td class="whitespace-nowrap">@if ($certificate->isExpired())<x-ui.badge tone="danger">Ended {{ $certificate->expires_on->format('M j, Y') }}</x-ui.badge>@else{{ $certificate->expires_on?->format('M j, Y') ?? 'No end' }}@endif</td>
                    <td class="whitespace-nowrap"><a href="{{ route('certificate.verify', $certificate->number) }}" class="font-medium text-accent-dark hover:underline">{{ $certificate->number }}</a></td>
                    <td class="text-right"><x-ui.button variant="secondary" :href="route('certificate.download', $certificate)">Download<span class="sr-only"> the certificate for {{ $certificate->course_title }}</span></x-ui.button></td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $certificates->links() }}
    @endif
</div>
