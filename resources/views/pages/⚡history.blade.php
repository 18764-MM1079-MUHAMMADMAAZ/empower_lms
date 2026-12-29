<?php

use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Services\CourseProgress;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Everything one was ever enrolled in, in every practice. It stays when access to a practice has ended. */
new #[Layout('layouts::portal'), Title('Training history')] class extends Component
{
    use WithPagination;

    public function render(CourseProgress $progress): View
    {
        $enrollments = Enrollment::query()->with(['course', 'company', 'certificate'])->whereRelation('member', 'user_id', auth()->id())
            ->latest('enrolled_at')->latest('id')->paginate(25);

        return $this->view(['enrollments' => $enrollments, 'progress' => $progress->for($enrollments->getCollection())]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Training history" description="Every course you were enrolled in, in all of your practices." />

    @if ($enrollments->isEmpty())
        <x-ui.empty-state title="Nothing here yet">Courses appear here once they are assigned to you.</x-ui.empty-state>
    @else
        <x-ui.table caption="Training history">
            <x-slot:head><th scope="col">Course</th><th scope="col">Enrolled</th><th scope="col">Finished</th><th scope="col">Progress</th><th scope="col">Status</th><th scope="col">Certificate</th></x-slot:head>
            @foreach ($enrollments as $enrollment)
                <tr wire:key="enrollment-{{ $enrollment->id }}">
                    <td class="font-medium">{{ $enrollment->course->title }}<span class="block text-xs font-normal text-empower-subtle">{{ $enrollment->company->name }}{{ $enrollment->cycle > 1 ? ', time '.$enrollment->cycle : '' }}</span></td>
                    <td class="whitespace-nowrap">{{ $enrollment->enrolled_at->local()->format('M j, Y') }}</td>
                    <td class="whitespace-nowrap">{{ $enrollment->completed_at?->local()->format('M j, Y') ?? '–' }}@if ($enrollment->expires_on !== null)<span @class(['block text-xs', 'text-danger' => $enrollment->isExpired(), 'text-empower-subtle' => ! $enrollment->isExpired()])>{{ $enrollment->isExpired() ? 'Ended' : 'Valid until' }} {{ $enrollment->expires_on->format('M j, Y') }}</span>@endif</td>
                    <td><x-ui.progress :progress="$progress[$enrollment->id]" :label="'Progress in '.$enrollment->course->title" class="w-32" /></td>
                    <td><x-ui.badge :tone="$enrollment->status->tone()">{{ $enrollment->status->label() }}</x-ui.badge></td>
                    <td>@if ($enrollment->certificate !== null)<a href="{{ route('certificate.download', $enrollment->certificate) }}" class="font-medium text-accent-dark hover:underline">Download<span class="sr-only"> the certificate for {{ $enrollment->course->title }}</span></a>@else–@endif</td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $enrollments->links() }}
    @endif
</div>
