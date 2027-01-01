<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Levels\Actions\ShowLeaderboard;
use App\Modules\Levels\Data\Level;
use App\Modules\Levels\Enums\PointSource;
use App\Modules\Levels\Services\PointTotals;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One's own points and level, and the leaderboard of the practice where it is shown. */
new #[Layout('layouts::portal'), Title('My level')] class extends Component
{
    private const int ROWS = 10;

    #[Url(except: 'levels')]
    public string $tab = 'levels';

    public function showToStaff(bool $isShown, CompanyContext $context, ShowLeaderboard $show): void
    {
        $show->handle($context->current() ?? abort(403), $isShown, auth()->user());
    }

    public function render(CompanyContext $context, PointTotals $totals, ShowLeaderboard $show): View
    {
        [$user, $company] = [auth()->user(), $context->current()];
        $mayChange = $company !== null && $show->mayChange($user, $company->id);
        $hasLeaderboard = $company !== null && ($company->shows_leaderboard || $mayChange);
        $tab = $hasLeaderboard && $this->tab === 'leaderboard' ? 'leaderboard' : 'levels';
        $counts = $totals->countsOf($user);

        return $this->view([
            'company' => $company,
            'counts' => $counts,
            'level' => $totals->level($counts),
            'mayChange' => $mayChange,
            'hasLeaderboard' => $hasLeaderboard,
            'chosen' => $tab,
            'rows' => $tab === 'leaderboard' ? $this->rows($totals, $company) : [],
        ]);
    }

    /** @return list<object{user_id: int, name: string, points: int, rank: int}> the best, and oneself wherever one stands */
    private function rows(PointTotals $totals, Company $company): array
    {
        return $totals->leaderboard($company)->filter(fn (object $row, int $index): bool => $index < self::ROWS || $row->user_id === auth()->id())->values()->all();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My level" description="Learning gives you points, and points take you to the next level." />

    <section data-tour="mine" aria-label="Your level" class="grid overflow-hidden rounded-xl border border-empower-border bg-white lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="flex flex-col gap-5 p-5 sm:flex-row sm:items-center sm:gap-6 sm:p-6">
            <x-level-star :number="$level->number" class="size-24" />
            <div class="flex min-w-0 grow flex-col gap-3">
                <div>
                    <p class="text-xl font-semibold text-navy">Level {{ $level->number }}</p>
                    <p class="text-sm text-empower-subtle">{{ number_format($level->points) }} {{ Str::plural('point', $level->points) }} so far</p>
                </div>
                <div role="progressbar" aria-label="Way to the next level" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $level->percent() }}" class="h-2 max-w-xl overflow-hidden rounded-[2px] bg-neutral-soft"><div class="h-full bg-accent-dark" style="width: {{ $level->percent() }}%"></div></div>
                <p class="text-sm">{{ $level->pointsToNext() === null ? 'You are on the highest level. Outstanding!' : number_format($level->pointsToNext()).' more '.Str::plural('point', $level->pointsToNext()).' to level '.($level->number + 1) }}</p>
            </div>
        </div>
        <div class="flex flex-col gap-2 border-t border-empower-border bg-page p-5 lg:border-t-0 lg:border-l">
            <h2 class="text-sm font-semibold text-navy">How you get points</h2>
            <dl class="grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-4 gap-y-1.5 text-sm tabular-nums">
                @foreach (PointSource::cases() as $source)
                    <dt>{{ $source->label() }}</dt><dd class="text-right font-medium text-navy">+{{ $source->points() }}</dd><dd class="text-right text-empower-subtle">{{ number_format($counts[$source->value]) }} done</dd>
                @endforeach
            </dl>
        </div>
    </section>

    @if ($hasLeaderboard)
        <x-ui.segments data-tour="tabs" label="Show" property="tab" :options="['levels' => 'All levels', 'leaderboard' => 'Leaderboard']" :$chosen class="self-start" />
    @endif

    @if ($chosen === 'levels')
        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">All levels</h2>
            <ol class="grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-3">
                @foreach (range(1, Level::HIGHEST) as $number)
                    @php($look = $number === $level->number ? 'now' : ($number < $level->number ? 'reached' : 'ahead'))
                    <li wire:key="level-{{ $number }}" @if ($look === 'now') aria-current="true" @endif @class(['flex flex-col items-center gap-1.5 rounded-xl border px-3 py-4 text-center text-sm', $look === 'now' ? 'border-navy bg-info-soft' : 'border-empower-border bg-white'])>
                        <x-level-star :$number :$look class="size-14" />
                        <span class="sr-only">Level {{ $number }}, from</span>
                        <span class="tabular-nums text-empower-text">{{ number_format(Level::startsAt($number)) }} points</span>
                        <span @class(['text-xs', 'font-semibold text-navy' => $look === 'now', 'text-empower-subtle' => $look !== 'now'])>{{ ['now' => 'You are here', 'reached' => 'Reached', 'ahead' => 'Ahead'][$look] }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @else
        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-navy">Leaderboard of {{ $company->name }}</h2>
                    <p class="text-sm text-empower-subtle">The ten people with the most points from this practice, and your own place.</p>
                </div>
                @if ($mayChange && $company->shows_leaderboard)<x-ui.button variant="secondary" wire:click="showToStaff(false)">Hide from staff</x-ui.button>@endif
            </div>

            @if ($mayChange && ! $company->shows_leaderboard)
                <x-ui.alert tone="info" title="Only Practice Admins see this now">
                    <div class="flex flex-wrap items-center justify-between gap-3"><span>When you show it, everyone in the practice sees the names and points of the best ten.</span><x-ui.button is-small wire:click="showToStaff(true)">Show to staff</x-ui.button></div>
                </x-ui.alert>
            @endif

            @if ($rows === [])
                <x-ui.empty-state title="No points yet">People appear here once they finish a lesson.</x-ui.empty-state>
            @else
                <x-ui.table caption="Leaderboard">
                    <x-slot:head><th scope="col" class="w-20">Place</th><th scope="col">Name</th><th scope="col" class="text-right">Points</th></x-slot:head>
                    @foreach ($rows as $row)
                        @php($isMe = $row->user_id === auth()->id())
                        <tr wire:key="row-{{ $row->user_id }}" @class(['bg-info-soft' => $isMe])>
                            <td><span @class(['inline-flex h-7 min-w-7 items-center justify-center rounded-full px-1.5 font-semibold tabular-nums', $row->rank <= 3 ? 'bg-navy text-white' : 'text-empower-subtle'])>{{ $row->rank }}</span></td>
                            <td class="font-medium break-words">{{ $row->name }}@if ($isMe)<span class="font-normal text-empower-subtle"> (you)</span>@endif</td>
                            <td class="text-right tabular-nums">{{ number_format($row->points) }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </section>
    @endif
</div>
