<?php

use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Models\Company;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Services\SystemStatus;
use App\Modules\Reports\Enums\Period;
use App\Modules\Reports\Services\Overview;
use App\Modules\Reports\Services\PlatformCharts;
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

    public function render(PlatformAccess $platform, Overview $overview, PlatformCharts $charts, SystemStatus $system): View
    {
        abort_unless($platform->isAdmin(auth()->user()), 404);

        $attention = $system->attention();
        $comparison = $attention['run'];

        $period = Period::tryFrom($this->period) ?? Period::Months;

        return $this->view([
            'chosen' => $period, 'numbers' => $overview->ofPlatform(), 'behind' => $overview->practicesBehind(),
            'activity' => $charts->activity($period), 'standing' => $charts->standing(), 'courses' => $charts->courses(), 'trainingRoles' => $charts->trainingRoles(),
            'partners' => $charts->partners(), 'states' => $charts->states(), 'ending' => $charts->endingPackages(), 'latest' => $charts->latestCertificates(),
            'tasks' => array_filter([
            ['route' => 'platform.companies', 'parameters' => ['only' => 'not-linked'], 'label' => 'Practices not linked to the Marketplace', 'text' => 'Nobody can sign in to them yet.', 'count' => Company::query()->whereNull('external_practice_id')->count()],
            ['route' => 'platform.approvals', 'label' => 'Role requests to decide', 'text' => 'Their practice has no admin who could.', 'count' => RoleRequest::query()->where('status', RoleRequestStatus::Pending)->count()],
            ['route' => 'platform.setups', 'label' => 'Account setups that failed', 'text' => 'These people are waiting to get in.', 'count' => $attention['setups']],
            ['route' => 'platform.events', 'label' => 'Marketplace events that failed', 'text' => 'Access may be out of date.', 'count' => $attention['events']],
            ['route' => 'platform.reconciliation', 'label' => 'Marketplace comparison: '.($comparison === null ? '' : str($comparison->status->label())->lcfirst()), 'count' => $comparison !== null && ! in_array($comparison->status, [ReconciliationStatus::Completed, ReconciliationStatus::Running], true) ? 1 : 0],
        ], fn (array $task): bool => $task['count'] > 0),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Platform overview" description="All practices on Empower LMS." />

    <section data-tour="tasks" class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Needs attention</h2>
        @if ($tasks === [])
            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t-2 border-b border-t-navy border-b-empower-border px-3 py-3 text-sm"><x-ui.badge tone="success">Nothing is waiting for you</x-ui.badge><span class="text-empower-subtle">Requests and failures appear here, and in the bell.</span></p>
        @else
            <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border text-sm">
                @foreach ($tasks as $task)
                    <li wire:key="task-{{ $task['route'] }}">
                        <a href="{{ route($task['route'], $task['parameters'] ?? []) }}" wire:navigate class="group flex items-baseline gap-4 px-3 py-3 hover:bg-page">
                            <span class="w-10 shrink-0 text-right text-base font-semibold text-navy tabular-nums">{{ number_format($task['count']) }}</span>
                            <span class="min-w-0"><span class="font-medium text-accent-dark group-hover:underline">{{ $task['label'] }}</span>@isset($task['text'])<span class="block text-empower-subtle">{{ $task['text'] }}</span>@endisset</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @php
        $links = [
            'Active practices' => ['companies', route('platform.companies')],
            'With a training package' => ['approvals', route('platform.companies', ['only' => 'package'])],
            'Active people' => ['people', route('platform.reports')],
            'Unfinished courses' => ['courses', route('platform.reports', ['report' => 'unfinished'])],
            'Finished courses' => ['enrollments', route('platform.reports', ['report' => 'finished'])],
            'Certificates' => ['certificates', route('platform.reports', ['report' => 'certificates'])],
        ];
        $all = array_sum($standing);
        $notes = [
            'With a training package' => $numbers['Active practices'] === 0 ? null : intdiv(100 * $numbers['With a training package'], $numbers['Active practices']).'% of active practices',
            'Unfinished courses' => $standing['paused'] === 0 ? 'None paused' : number_format($standing['paused']).' paused',
            'Finished courses' => $all === 0 ? null : intdiv(100 * $standing['finished'], $all).'% of all enrollments',
        ];
        ['enrolled' => $enrolled, 'finished' => $finished] = $activity['trends'];
    @endphp

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">The platform today</h2>
        <div data-tour="numbers" class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-empower-border bg-empower-border md:grid-cols-3 2xl:grid-cols-6">
            @foreach ($numbers as $label => $value)<x-ui.tile :$label :$value :icon="$links[$label][0]" :href="$links[$label][1]" :note="$notes[$label] ?? null" wire:key="number-{{ $loop->index }}" />@endforeach
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-semibold text-navy">Training activity</h2>
            <div data-tour="period" role="group" aria-label="Show the last" class="flex rounded-lg border border-empower-field bg-white p-0.5 text-sm">
                @foreach (App\Modules\Reports\Enums\Period::cases() as $option)
                    <button type="button" wire:key="period-{{ $option->value }}" wire:click="$set('period', '{{ $option->value }}')" aria-pressed="{{ $option === $chosen ? 'true' : 'false' }}" @class(['min-h-9 rounded-[4px] px-3 font-medium sm:min-h-7.5', $option === $chosen ? 'bg-navy text-white' : 'text-empower-text hover:bg-page'])>{{ $option->label() }}</button>
                @endforeach
            </div>
        </div>
        <div class="grid gap-6 transition-opacity xl:grid-cols-3" wire:loading.class="opacity-60" wire:target="period">
            <x-ui.card title="Enrolled and finished" data-tour="activity" class="xl:col-span-2">
                @if ($enrolled->total() + $finished->total() === 0)
                    <p class="text-sm text-empower-subtle">Nobody was enrolled or finished a course in this time. The lines appear with the first enrollment.</p>
                @endif
                <x-chart.trend wire:key="trend-{{ $chosen->value }}" caption="Enrollments and finished courses in the last {{ $chosen->label() }}" :steps="$activity['steps']" :series="[
                    'Enrolled' => ['values' => $enrolled->values, 'text' => 'text-accent', 'background' => 'bg-accent'],
                    'Finished' => ['values' => $finished->values, 'text' => 'text-success', 'background' => 'bg-success'],
                ]" />
            </x-ui.card>
            <x-ui.card title="Compared with the {{ $chosen->label() }} before">
                <dl class="flex grow flex-col justify-between divide-y divide-empower-border">
                    @foreach ($activity['trends'] as $key => $trend)
                        <div wire:key="compare-{{ $key }}" class="flex grow items-center justify-between gap-4 py-3 first:pt-0 last:pb-0">
                            <div class="flex min-w-0 flex-col-reverse gap-1">
                                <dt class="text-sm">{{ $trend->name }}</dt>
                                <dd class="flex flex-wrap items-baseline gap-x-2.5"><span class="text-2xl leading-none font-semibold text-navy">{{ number_format($trend->total()) }}</span>
                                    <span class="text-xs text-empower-subtle">@if ($trend->before === 0)none before @else @if (abs($trend->change()) < 1000)<strong class="font-semibold text-empower-text">{{ $trend->change() > 0 ? '+' : ($trend->change() < 0 ? '−' : '') }}{{ number_format(abs($trend->change())) }}%</strong> @endif from {{ number_format($trend->before) }}@endif</span></dd>
                            </div>
                            <x-chart.spark :values="$trend->values" class="mr-1 shrink-0" />
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Where training stands</h2>
        <div class="grid gap-6 xl:grid-cols-3">
            <div class="grid gap-6 lg:max-xl:grid-cols-2 xl:content-start">
                <x-ui.card title="All enrollments" data-tour="standing">
                    <p class="flex items-baseline gap-3"><span class="text-5xl leading-none font-semibold tracking-tight text-navy">{{ $all === 0 ? '–' : intdiv(100 * $standing['finished'], $all).'%' }}</span><span class="text-sm text-empower-subtle">{{ $all === 0 ? 'No enrollments yet' : 'finished' }}</span></p>
                    <x-chart.split :parts="[
                        ['name' => 'Finished', 'value' => $standing['finished'], 'background' => 'bg-success'],
                        ['name' => 'Enrolled, not finished', 'value' => $standing['active'], 'background' => 'bg-accent', 'ink' => 'text-navy-dark'],
                        ['name' => 'Paused', 'value' => $standing['paused'], 'background' => 'bg-warning-mark', 'ink' => 'text-navy-dark'],
                    ]" />
                </x-ui.card>
                <x-ui.card title="By training role">
                    @if ($trainingRoles->isEmpty())
                        <p class="text-sm text-empower-subtle">How far each role is appears here once people are enrolled.</p>
                    @else
                        <x-chart.bars :rows="$trainingRoles" done="Finished" open="Not finished" />
                    @endif
                </x-ui.card>
            </div>
            <x-ui.card title="Courses with the most enrollments" class="xl:col-span-2">
                @if ($courses->isEmpty())
                    <p class="text-sm text-empower-subtle">Courses appear here once people are enrolled in them.</p>
                @else
                    <x-chart.bars :rows="$courses->map(fn (array $course): array => [...$course, 'href' => route('platform.reports', ['report' => 'enrollments', 'courseId' => $course['id']])])" done="Finished" open="Not finished" />
                @endif
            </x-ui.card>
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Practices</h2>
        <div class="grid gap-6 xl:grid-cols-3">
            <x-ui.card title="Where they are" data-tour="states">
                @if ($states === [])<p class="text-sm text-empower-subtle">There is no active practice yet.</p>@else<x-chart.states :$states />@endif
            </x-ui.card>
            <div class="grid gap-6 xl:col-span-2 xl:content-start">
                <x-ui.card title="Training packages by partner">
                    @if ($partners->isEmpty())
                        <p class="text-sm text-empower-subtle">There is no active practice yet.</p>
                    @else
                        <x-chart.bars :rows="$partners" done="With a package" open="Without" color="bg-accent-dark" rest="bg-empower-border" />
                    @endif
                </x-ui.card>
                <x-ui.card title="Packages that end in the next 90 days" data-tour="ending">
                    @if ($ending->isEmpty())
                        <p class="text-sm text-empower-subtle">No practice loses its training in this time. Packages without an end are not listed.</p>
                    @else
                        <ul class="flex flex-col divide-y divide-empower-border text-sm">
                            @foreach ($ending as $package)
                                <li wire:key="ending-{{ $loop->index }}" class="flex items-baseline justify-between gap-4 py-2.5 first:pt-0 last:pb-0">
                                    <a href="{{ route('platform.companies', ['search' => $package['name']]) }}" wire:navigate class="min-w-0 font-medium break-words text-accent-dark hover:underline">{{ $package['name'] }}</a>
                                    <span class="shrink-0 text-right"><x-ui.badge :tone="$package['days'] <= 14 ? 'danger' : ($package['days'] <= 30 ? 'warning' : 'neutral')">{{ $package['days'] === 0 ? 'Today' : $package['days'].' '.Str::plural('day', $package['days']) }}</x-ui.badge><span class="block text-xs text-empower-subtle">{{ $package['ends']->format('M j, Y') }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
            </div>
        </div>
    </section>

    @if ($behind->isNotEmpty() || $latest->isNotEmpty())
        <div class="grid items-start gap-6 xl:grid-cols-3">
            @if ($behind->isNotEmpty())
                <section data-tour="behind" class="flex min-w-0 flex-col gap-3 xl:col-span-2">
                    <h2 class="text-base font-semibold text-navy">Practices with the most unfinished training</h2>
                    <x-ui.table caption="Practices with the most unfinished training">
                        <x-slot:head><x-ui.th>Practice</x-ui.th><x-ui.th class="num">Unfinished</x-ui.th><x-ui.th class="num">Enrollments</x-ui.th><x-ui.th class="w-2/5">Finished</x-ui.th></x-slot:head>
                        @foreach ($behind as $practice)
                            <tr wire:key="behind-{{ $loop->index }}">
                                <td><a href="{{ route('platform.reports', ['report' => 'unfinished', 'practice' => $practice['name']]) }}" wire:navigate class="font-medium break-words text-accent-dark hover:underline">{{ $practice['name'] }}</a></td>
                                <td class="num">{{ number_format($practice['open']) }}</td>
                                <td class="num">{{ number_format($practice['progress']->total) }}</td>
                                <td><x-ui.progress :progress="$practice['progress']" :label="'Finished enrollments of '.$practice['name']" class="min-w-32" /></td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </section>
            @endif
            @if ($latest->isNotEmpty())
                <section class="flex min-w-0 flex-col gap-3">
                    <h2 class="text-base font-semibold text-navy">Latest certificates</h2>
                    <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border text-sm">
                        @foreach ($latest as $certificate)
                            <li wire:key="certificate-{{ $certificate->id }}" class="flex items-start justify-between gap-4 px-3 py-2.5">
                                <span class="min-w-0 break-words"><span class="font-medium">{{ $certificate->learner_name }}</span><span class="block text-empower-subtle">{{ $certificate->course_title }}</span><span class="block text-xs text-empower-subtle">{{ $certificate->company_name }}</span></span>
                                <span class="shrink-0 text-xs text-empower-subtle">{{ $certificate->completed_at->format('M j, Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    @endif
</div>
