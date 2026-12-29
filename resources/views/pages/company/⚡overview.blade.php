<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Reports\Services\Overview;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Practice overview')] class extends Component
{
    #[Locked]
    public int $companyId;

    public function mount(CompanyContext $context): void
    {
        $this->companyId = $context->current()?->id ?? abort(403);
    }

    public function render(CompanyContext $context, ReportAccess $reports, Overview $overview, CompanyAccess $access): View
    {
        $company = $context->current();
        $user = auth()->user();

        // The practice was switched in another tab: this page is out of date.
        abort_unless($company instanceof Company && $company->id === $this->companyId, 419);
        abort_if($reports->kinds($user, $company->id) === [], 403);

        return $this->view([
            ...$overview->ofCompany($user, $company),
            'company' => $company,
            'all' => $access->allows($user, $company->id, CompanyPermission::ViewReports),
            'packages' => $company->entitlements()->effective()->orderBy('starts_at')->get(),
            'admins' => $access->membersWith($company->id, CompanyPermission::ManageRoles)->sortBy('name')->pluck('name'),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Practice overview" :description="$all ? $company->name : $company->name.', the people of the departments you manage'">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('company.reports')" wire:navigate>Reports</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <x-ui.figures data-tour="numbers">
        @foreach ($numbers as $label => $value)<x-ui.stat :$label :$value wire:key="number-{{ $loop->index }}" />@endforeach
    </x-ui.figures>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <section data-tour="courses" class="flex min-w-0 flex-col gap-3 lg:col-span-2">
            <h2 class="text-base font-semibold text-navy">Courses with the most unfinished training</h2>
            @if ($courses->isEmpty())
                <x-ui.empty-state title="Nobody is enrolled yet">Enroll people, or add a course rule that does it for you.</x-ui.empty-state>
            @else
                <x-ui.table caption="Finished training by course">
                    <x-slot:head><x-ui.th>Course</x-ui.th><x-ui.th class="num">Unfinished</x-ui.th><x-ui.th class="num">Enrolled</x-ui.th><x-ui.th class="w-2/5">Finished</x-ui.th></x-slot:head>
                    @foreach ($courses as $course)
                        <tr wire:key="course-{{ $loop->index }}">
                            <td class="font-medium break-words">{{ $course['title'] }}</td>
                            <td class="num">{{ number_format($course['open']) }}</td>
                            <td class="num">{{ number_format($course['progress']->total) }}</td>
                            <td><x-ui.progress :progress="$course['progress']" :label="'Finished enrollments in '.$course['title']" class="min-w-32" /></td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </section>

        <x-ui.card data-tour="practice" title="Practice">
            <dl class="flex flex-col gap-3 text-sm">
                @foreach (['Name' => $company->name, 'Partner' => $company->partner->label(), 'Practice ID' => $company->external_practice_id, 'State' => config("states.{$company->state_code}") ?? 'Not known', 'Practice admins' => $admins->join(', ') ?: 'None yet'] as $name => $value)
                    <div wire:key="profile-{{ $loop->index }}"><dt class="text-empower-subtle">{{ $name }}</dt><dd class="font-medium break-words">{{ $value }}</dd></div>
                @endforeach
                <div>
                    <dt class="text-empower-subtle">Training package</dt>
                    @forelse ($packages as $package)
                        <dd class="font-medium">{{ str($package->product ?? 'Training')->headline() }}<span class="font-normal text-empower-subtle">, {{ $package->ends_at === null ? 'no end date' : 'until '.$package->ends_at->local()->format('M j, Y') }}</span></dd>
                    @empty
                        <dd><x-ui.badge tone="warning">None active</x-ui.badge></dd>
                    @endforelse
                </div>
            </dl>
            <p class="text-xs text-empower-subtle">Name, state and package come from Empower Marketplace.</p>
        </x-ui.card>
    </div>
</div>
