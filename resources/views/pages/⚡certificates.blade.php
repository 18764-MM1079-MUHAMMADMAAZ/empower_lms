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
        return $this->view(['certificates' => Certificate::query()->where('user_id', auth()->id())->latest('completed_at')->latest('id')->paginate(24)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My certificates" description="You keep these, whatever happens to your access." />

    @if ($certificates->isEmpty())
        <x-ui.empty-state title="No certificates yet">You get one when you finish a course that gives a certificate.</x-ui.empty-state>
    @else
        <ul data-tour="table" class="grid grid-cols-[repeat(auto-fill,minmax(min(17rem,100%),1fr))] gap-5">
            @foreach ($certificates as $certificate)
                <x-certificate-card :$certificate wire:key="certificate-{{ $certificate->id }}" />
            @endforeach
        </ul>
        {{ $certificates->links() }}
    @endif
</div>
