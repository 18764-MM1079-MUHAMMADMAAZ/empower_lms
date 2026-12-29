<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Course rules')] class extends Component
{
    public function render(CompanyContext $context): View
    {
        $company = $context->current() ?? abort(403);
        $this->authorize('manageCourses', $company);

        return $this->view(['company' => $company, 'global' => CourseAssignmentRule::query()->inEffect()->reaching($company)->whereNull('company_id')
            ->with(['course', 'trainingRole'])->whereHas('course', fn ($course) => $course->availableTo($company))->orderBy('id')->get()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Course rules" description="Rules enroll people by themselves, now and when they join later. They only add courses and never take one away.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'rule' })">New rule</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <livewire:assignment-rules :company-id="$company->id" />

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Rules from Empower</h2>
        @if ($global->isEmpty())
            <x-ui.empty-state title="No rules from Empower">Rules that Empower sets for practices like yours appear here.</x-ui.empty-state>
        @else
            <p class="text-sm text-empower-subtle">If one does not fit your practice, add a rule of your own that leaves out the course.</p>
            <x-ui.table caption="Rules from Empower">
                <x-slot:head><th scope="col">Who</th><th scope="col">Course</th></x-slot:head>
                @foreach ($global as $rule)
                    <tr wire:key="global-{{ $rule->id }}"><td>{{ $rule->trainingRole?->name ?? 'Everyone' }}</td><td>{{ $rule->course->title }}</td></tr>
                @endforeach
            </x-ui.table>
        @endif
    </section>
</div>
