<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Entitlements\Services\AccessDecision;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('My training')] class extends Component
{
    public function render(CompanyContext $context, AccessDecision $decision, CourseEntry $entry): View
    {
        $company = $context->current() ?? abort(403);
        $user = auth()->user();
        $enrollments = $entry->enrollments($user, $company)->with('course')->where('status', '!=', EnrollmentStatus::Withdrawn)
            ->orderByDesc('cycle')->get()
            // Only the latest time someone takes a course; what is still to be done comes first.
            ->unique('course_id')
            ->sortBy(fn ($enrollment): array => [$enrollment->status->isOpen() ? 0 : 1, $enrollment->course->title])->values();

        return $this->view([
            'company' => $company,
            'access' => $decision->for($user, $company),
            'enrollments' => $enrollments,
            'closed' => $entry->closed($user, $company, $enrollments),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My training" :description="$company->name" />

    @unless ($access->isAllowed())
        <x-ui.alert tone="warning" title="Training is not available right now">{{ $access->message() }}</x-ui.alert>
    @endunless

    @if ($enrollments->isNotEmpty())
        <ul class="grid gap-4 md:grid-cols-2">
            @foreach ($enrollments as $enrollment)
                <li wire:key="enrollment-{{ $enrollment->id }}">
                    <x-ui.card :title="$enrollment->course->title" class="h-full">
                        <x-slot:actions><x-ui.badge :tone="$enrollment->status->tone()">{{ $enrollment->status->label() }}</x-ui.badge></x-slot:actions>
                        <p class="text-sm text-empower-muted">{{ $enrollment->completed_at === null ? 'Since '.$enrollment->enrolled_at->format('M j, Y') : 'Finished on '.$enrollment->completed_at->format('M j, Y') }}</p>
                        @if (! isset($closed[$enrollment->id]))
                            <div><x-ui.button :href="route('training', $enrollment)" wire:navigate>Open<span class="sr-only"> {{ $enrollment->course->title }}</span></x-ui.button></div>
                        @elseif ($access->isAllowed())
                            <p class="text-sm">{{ $closed[$enrollment->id] }}</p>
                        @endif
                    </x-ui.card>
                </li>
            @endforeach
        </ul>
    @elseif ($access->isAllowed())
        <x-ui.empty-state title="No courses yet">Courses appear here once they are assigned to you.</x-ui.empty-state>
    @endif
</div>
