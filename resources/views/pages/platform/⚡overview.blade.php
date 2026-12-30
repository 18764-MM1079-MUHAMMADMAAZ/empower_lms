<?php

use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Services\SystemStatus;
use App\Modules\Reports\Enums\Period;
use App\Modules\Reports\Services\Overview;
use App\Modules\Reports\Services\PlatformCharts;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Platform overview')] class extends Component
{
    #[Url(except: '12-months')]
    public string $period = '12-months';

    /** Which list of "Where training stands" is open. */
    #[Url(except: 'practices')]
    public string $by = 'practices';

    public function render(PlatformAccess $platform, Overview $overview, PlatformCharts $charts, SystemStatus $system): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Overview), 404);

        $mine = $platform->permissions(auth()->user());
        // Null for a page that is not theirs: the number stays, the link goes.
        $link = fn (PlatformPermission $page, array $parameters = []): ?string => in_array($page, $mine, true) ? route($page->route(), $parameters) : null;

        $period = Period::tryFrom($this->period) ?? Period::Months;
        $by = in_array($this->by, ['courses', 'roles'], true) ? $this->by : 'practices';
        $standing = $charts->standing();
        $numbers = $overview->ofPlatform();
        $ending = $charts->endingPackages();
        // Without any enrollment there is nothing to draw. The page then says how to begin.
        $hasTraining = array_sum($standing) > 0;

        return $this->view([
            'numbers' => $numbers, 'standing' => $standing, 'hasTraining' => $hasTraining, 'lately' => $charts->lately(),
            'tasks' => $this->tasks($link, $system, $ending->where('days', '<=', 30)->count()),
            'steps' => $hasTraining ? [] : $this->firstSteps($link, $numbers),
            'chosenPeriod' => $period, 'activity' => $hasTraining ? $charts->activity($period) : null,
            'chosenList' => $by, 'rows' => match (true) {
                ! $hasTraining => collect(),
                $by === 'courses' => $charts->courses()->map(fn (array $course): array => [...$course, 'href' => $link(PlatformPermission::Reports, ['report' => 'enrollments', 'courseId' => $course['id']])]),
                $by === 'roles' => $charts->trainingRoles(),
                default => $overview->practicesBehind()->map(fn (array $practice): array => [...$practice, 'href' => $link(PlatformPermission::Reports, ['report' => 'unfinished', 'practice' => $practice['name']])]),
            },
            'latest' => $charts->latestCertificates(), 'link' => $link,
            'partners' => $charts->partners(), 'states' => $charts->states(), 'ending' => $ending,
        ]);
    }

    /**
     * @param  Closure(PlatformPermission, array<string, mixed>=): ?string  $link
     * @return list<array{href: string, label: string, text: string, count: int}> what waits for a decision, as far as this person can decide it
     */
    private function tasks(Closure $link, SystemStatus $system, int $packagesEnding): array
    {
        $attention = $system->attention();
        $comparison = $attention['run'];
        $isUnsettled = $comparison !== null && ! in_array($comparison->status, [ReconciliationStatus::Completed, ReconciliationStatus::Running], true);

        return array_values(array_filter([
            ['href' => $link(PlatformPermission::Approvals), 'label' => 'Role requests to decide', 'text' => 'Their practice has no admin who could.', 'count' => RoleRequest::query()->where('status', RoleRequestStatus::Pending)->count()],
            ['href' => $link(PlatformPermission::Setups), 'label' => 'Account setups that failed', 'text' => 'These people are waiting to get in.', 'count' => $attention['setups']],
            ['href' => $link(PlatformPermission::Companies, ['only' => 'not-linked']), 'label' => 'Practices not linked to the Marketplace', 'text' => 'Nobody can sign in to them yet.', 'count' => Company::query()->whereNull('external_practice_id')->count()],
            ['href' => '#packages', 'label' => 'Training packages that end within 30 days', 'text' => 'These practices lose their training unless they buy again.', 'count' => $packagesEnding],
            ['href' => $link(PlatformPermission::Events), 'label' => 'Marketplace events that failed', 'text' => 'Access may be out of date.', 'count' => $attention['events']],
            ['href' => $link(PlatformPermission::Reconciliation), 'label' => 'Marketplace comparison: '.($comparison === null ? '' : str($comparison->status->label())->lcfirst()), 'text' => 'The nightly check of who has access did not end as it should.', 'count' => (int) $isUnsettled],
        ], fn (array $task): bool => $task['count'] > 0 && $task['href'] !== null));
    }

    /**
     * @param  Closure(PlatformPermission, array<string, mixed>=): ?string  $link
     * @param  array<string, int>  $numbers
     * @return list<array{isDone: bool, label: string, text: string, href: string|null, action: string}>
     */
    private function firstSteps(Closure $link, array $numbers): array
    {
        $courses = Course::query()->whereNull('owner_company_id')->where('status', CourseStatus::Published)->count();

        return [
            ['isDone' => $numbers['Active practices'] > 0, 'label' => 'Practices are here', 'text' => 'They come from the Marketplace, or from Moodle through the data import.', 'href' => $link(PlatformPermission::Companies), 'action' => 'See companies'],
            ['isDone' => $numbers['With a training package'] > 0, 'label' => 'A practice has a training package', 'text' => 'It is bought in the Marketplace and arrives here by itself.', 'href' => $link(PlatformPermission::Companies, ['only' => 'package']), 'action' => 'See who has one'],
            ['isDone' => $courses > 0, 'label' => 'A global course is published', 'text' => 'Create a course, add its lessons and publish it.', 'href' => $link(PlatformPermission::Courses), 'action' => 'Go to courses'],
            ['isDone' => false, 'label' => 'People are enrolled', 'text' => 'Practice Admins enroll their people, or a rule does it for all practices.', 'href' => $link(PlatformPermission::Rules), 'action' => 'Set up a rule'],
        ];
    }
};
?>

@php
    $all = array_sum($standing);
    $percent = $all === 0 ? '–' : intdiv(100 * $standing['finished'], $all).'%';
@endphp

<div class="flex flex-col gap-8">
    <x-ui.page-header title="Platform overview" description="How training is going in all practices, and what needs you.">
        <x-slot:actions>@if ($link(PlatformPermission::Reports) !== null)<x-ui.button variant="secondary" :href="$link(PlatformPermission::Reports)" wire:navigate>All reports</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>

    <section data-tour="tasks" aria-labelledby="attention" class="flex flex-col gap-3">
        @if ($tasks === [])
            <div class="flex items-center gap-3 rounded-xl border border-empower-border bg-page px-4 py-3 text-sm">
                <x-ui.check :is-done="true" />
                <p><strong id="attention" class="font-semibold text-navy">Nothing is waiting for you.</strong> <span class="text-empower-subtle">Requests and problems appear here.</span></p>
            </div>
        @else
            <h2 id="attention" class="text-base font-semibold text-navy">Needs attention</h2>
            <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border text-sm">
                @foreach ($tasks as $task)
                    <li wire:key="task-{{ $loop->index }}">
                        <a href="{{ $task['href'] }}" @if (! str_starts_with($task['href'], '#')) wire:navigate @endif class="group flex items-center gap-4 px-3 py-3 hover:bg-page">
                            <span class="w-10 shrink-0 text-right text-xl font-semibold text-navy tabular-nums">{{ number_format($task['count']) }}</span>
                            <span class="min-w-0 grow"><span class="font-medium text-accent-dark group-hover:underline">{{ $task['label'] }}</span><span class="block text-empower-subtle">{{ $task['text'] }}</span></span>
                            <svg class="size-4 shrink-0 text-empower-subtle" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section aria-label="In numbers" data-tour="numbers" class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-empower-border bg-empower-border xl:grid-cols-4">
        <x-ui.tile label="Active practices" :value="$numbers['Active practices']" icon="companies" :href="$link(PlatformPermission::Companies)" :note="number_format($numbers['With a training package']).' with a training package'" />
        <x-ui.tile label="Active people" :value="$numbers['Active people']" icon="people" :href="$link(PlatformPermission::Reports)" :note="$lately['joined'] === 0 ? 'Nobody new in the last 30 days' : number_format($lately['joined']).' new in the last 30 days'" />
        <x-ui.tile label="Unfinished courses" :value="$numbers['Unfinished courses']" icon="courses" :href="$link(PlatformPermission::Reports, ['report' => 'unfinished'])" :note="$all === 0 ? 'Nobody is enrolled yet' : 'of '.number_format($all).' enrollments'" />
        <x-ui.tile label="Certificates" :value="$numbers['Certificates']" icon="certificates" :href="$link(PlatformPermission::Reports, ['report' => 'certificates'])" :note="$lately['certificates'] === 0 ? 'None in the last 30 days' : number_format($lately['certificates']).' in the last 30 days'" />
    </section>

    @if (! $hasTraining)
        <x-ui.card title="Getting started" data-tour="steps">
            <x-slot:actions><span class="text-sm text-empower-subtle">{{ count(array_filter($steps, fn (array $step): bool => $step['isDone'])) }} of {{ count($steps) }} done</span></x-slot:actions>
            <p class="text-sm text-empower-subtle">Charts appear here once the first person is enrolled.</p>
            <ol class="divide-y divide-empower-border border-t border-empower-border text-sm">
                @foreach ($steps as $step)
                    <li wire:key="step-{{ $loop->index }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 last:pb-0">
                        <x-ui.check :is-done="$step['isDone']" />
                        <span class="min-w-0 flex-1 basis-56"><span class="font-medium text-navy">{{ $step['label'] }}</span><span class="sr-only">{{ $step['isDone'] ? ' (done)' : ' (still to do)' }}</span><span class="block text-empower-subtle">{{ $step['text'] }}</span></span>
                        @if ($step['href'] !== null)<x-ui.button :variant="$step['isDone'] ? 'ghost' : 'secondary'" is-small :href="$step['href']" wire:navigate>{{ $step['action'] }}</x-ui.button>@endif
                    </li>
                @endforeach
            </ol>
        </x-ui.card>
    @else
        @php(['enrolled' => $enrolled, 'finished' => $finished] = $activity['trends'])
        <div class="grid gap-6 xl:grid-cols-3">
            <x-ui.card title="Enrolled and finished" data-tour="activity" class="xl:col-span-2">
                <x-slot:actions><x-ui.segments data-tour="period" label="Show the last" property="period" :options="array_column(array_map(fn ($option): array => [$option->value, $option->label()], App\Modules\Reports\Enums\Period::cases()), 1, 0)" :chosen="$chosenPeriod->value" /></x-slot:actions>
                <div class="flex grow flex-col gap-5 transition-opacity" wire:loading.class="opacity-60" wire:target="period">
                    <dl class="flex flex-wrap gap-x-10 gap-y-3">
                        @foreach ([['Enrolled', $enrolled, 'bg-accent'], ['Finished', $finished, 'bg-success']] as [$name, $trend, $color])
                            <div wire:key="total-{{ $name }}" class="flex flex-col-reverse gap-1">
                                <dt class="flex items-center gap-2 text-sm"><span aria-hidden="true" class="{{ $color }} size-2.5 shrink-0 rounded-[2px]"></span>{{ $name }}</dt>
                                <dd class="flex items-baseline gap-2.5"><span class="text-2xl leading-none font-semibold text-navy">{{ number_format($trend->total()) }}</span>
                                    <span class="text-xs text-empower-subtle">{{ $trend->before === 0 ? 'none' : number_format($trend->before) }} in the {{ $chosenPeriod->label() }} before</span></dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($enrolled->total() + $finished->total() === 0)
                        <p class="rounded-lg bg-page px-4 py-8 text-center text-sm text-empower-subtle">Nobody was enrolled or finished a course in the last {{ $chosenPeriod->label() }}. Choose a longer time.</p>
                    @else
                        <x-chart.trend wire:key="trend-{{ $chosenPeriod->value }}" :has-legend="false" caption="Enrollments and finished courses in the last {{ $chosenPeriod->label() }}" :steps="$activity['steps']" :series="[
                            'Enrolled' => ['values' => $enrolled->values, 'text' => 'text-accent', 'background' => 'bg-accent'],
                            'Finished' => ['values' => $finished->values, 'text' => 'text-success', 'background' => 'bg-success'],
                        ]" />
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="All training today" data-tour="standing">
                <p class="flex flex-col gap-1.5"><span class="text-5xl leading-none font-semibold tracking-tight text-navy">{{ $percent }}</span><span class="text-sm">of all enrollments are finished</span></p>
                <x-chart.split :parts="[
                    ['name' => 'Finished', 'value' => $standing['finished'], 'background' => 'bg-success'],
                    ['name' => 'Not finished yet', 'value' => $standing['active'], 'background' => 'bg-accent', 'ink' => 'text-navy-dark'],
                    ['name' => 'Paused', 'note' => 'Stopped by an admin, for example during leave', 'value' => $standing['paused'], 'background' => 'bg-warning-mark', 'ink' => 'text-navy-dark'],
                ]" />
            </x-ui.card>
        </div>

        <div class="grid items-start gap-x-6 gap-y-8 xl:grid-cols-3">
            <section data-tour="behind" class="flex min-w-0 flex-col gap-3 xl:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="text-base font-semibold text-navy">Where training stands</h2>
                        <p class="text-sm text-empower-subtle">{{ ['practices' => 'Practices with the most unfinished training first.', 'courses' => 'Courses with the most enrollments first.', 'roles' => 'Training roles with the most enrollments first.'][$chosenList] }}</p></div>
                    <x-ui.segments label="Compare" property="by" :options="['practices' => 'Practices', 'courses' => 'Courses', 'roles' => 'Roles']" :chosen="$chosenList" />
                </div>
                @if ($rows->isEmpty())
                    <x-ui.empty-state title="No practice has unfinished training">Everybody who was enrolled has finished.</x-ui.empty-state>
                @else
                    <x-ui.table caption="Where training stands" class="transition-opacity" wire:loading.class="opacity-60" wire:target="by">
                        <x-slot:head><x-ui.th>{{ ['practices' => 'Practice', 'courses' => 'Course', 'roles' => 'Training role'][$chosenList] }}</x-ui.th><x-ui.th class="w-2/5">Finished</x-ui.th><x-ui.th class="num">Not finished</x-ui.th></x-slot:head>
                        @foreach ($rows as $row)
                            <tr wire:key="{{ $chosenList }}-{{ $loop->index }}">
                                <td>@isset($row['href'])<a href="{{ $row['href'] }}" wire:navigate class="font-medium break-words text-accent-dark hover:underline">{{ $row['name'] }}</a>@else<span class="font-medium">{{ $row['name'] }}</span>@endisset</td>
                                <td><x-ui.progress :progress="$row['progress']" :label="'Finished enrollments: '.$row['name']" class="min-w-20 sm:min-w-28" /></td>
                                <td class="num"><strong class="font-semibold text-navy">{{ number_format($row['progress']->total - $row['progress']->done) }}</strong> <span class="text-xs text-empower-subtle max-sm:hidden">of {{ number_format($row['progress']->total) }}</span></td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </section>

            <section class="flex min-w-0 flex-col gap-3">
                <div class="xl:min-h-11"><h2 class="text-base font-semibold text-navy">Latest certificates</h2>
                    <p class="text-sm text-empower-subtle">Who finished a course last.</p></div>
                @if ($latest->isEmpty())
                    <x-ui.empty-state title="No certificates yet">They appear when somebody finishes a course.</x-ui.empty-state>
                @else
                    <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border text-sm">
                        @foreach ($latest as $certificate)
                            <li wire:key="certificate-{{ $certificate->id }}" class="flex items-start justify-between gap-4 px-3 py-2.5">
                                <span class="min-w-0 break-words"><span class="font-medium">{{ $certificate->learner_name }}</span><span class="block text-xs text-empower-subtle">{{ $certificate->course_title }}, {{ $certificate->company_name }}</span></span>
                                <span class="shrink-0 text-xs leading-5 text-empower-subtle">{{ $certificate->completed_at->local()->format('M j, Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @endif

    @if ($states !== [])
        <div class="grid items-start gap-6 xl:grid-cols-3">
            <x-ui.card title="Where practices are" data-tour="states" class="xl:col-span-2"><x-chart.states :$states /></x-ui.card>

            <x-ui.card id="packages" title="Training packages" data-tour="ending" class="scroll-mt-22">
                <x-chart.bars :rows="$partners" done="With a package" open="Without" color="bg-accent-dark" rest="bg-empower-border" />
                <div class="flex flex-col gap-2 border-t border-empower-border pt-4">
                    <h3 class="text-sm font-semibold text-navy">Ending in the next 90 days</h3>
                    @if ($ending->isEmpty())
                        <p class="text-sm text-empower-subtle">None.</p>
                    @else
                        <ul class="divide-y divide-empower-border text-sm">
                            @foreach ($ending->take(5) as $package)
                                <li wire:key="ending-{{ $loop->index }}" class="flex items-baseline justify-between gap-4 py-2">
                                    <x-platform-link :href="$link(PlatformPermission::Companies, ['search' => $package['name']])" class="min-w-0 font-medium break-words">{{ $package['name'] }}</x-platform-link>
                                    <span class="shrink-0 text-right"><x-ui.badge :tone="$package['days'] <= 14 ? 'danger' : ($package['days'] <= 30 ? 'warning' : 'neutral')">{{ $package['days'] === 0 ? 'Today' : $package['days'].' '.Str::plural('day', $package['days']) }}</x-ui.badge><span class="block text-xs text-empower-subtle">{{ $package['ends']->local()->format('M j, Y') }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($ending->count() > 5 && $link(PlatformPermission::Reports) !== null)<a href="{{ $link(PlatformPermission::Reports, ['report' => 'packages']) }}" wire:navigate class="text-sm font-medium text-accent-dark hover:underline">See all {{ $ending->count() }} in the report</a>@endif
                    @endif
                </div>
            </x-ui.card>
        </div>
    @endif
</div>
