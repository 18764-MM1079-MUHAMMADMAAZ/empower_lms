<?php

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\LocalTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Audit log')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $practice = '';

    #[Url(except: '')]
    public string $person = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $until = '';

    public function updated(): void
    {
        $this->resetPage();
        $this->validate(
            ['from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d', ...(trim($this->from) === '' ? [] : ['after_or_equal:from'])]],
            ['until.after_or_equal' => 'The last day must not be before the first day.'],
        );
    }

    /** A date typed into the address is checked nowhere else. */
    private function date(string $text): ?string
    {
        return Validator::make(['date' => $text], ['date' => ['required', 'date_format:Y-m-d']])->passes() ? $text : null;
    }

    private function term(string $text): string
    {
        return '%'.addcslashes(trim($text), '%_\\').'%';
    }

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Audit), 404);

        return $this->view(['entries' => AuditLog::query()->with(['actor:id,name', 'company:id,name'])
            ->when(AuditAction::tryFrom($this->kind), fn (Builder $query, AuditAction $action) => $query->where('action', $action))
            ->when(trim($this->practice) !== '', fn (Builder $query) => $query->whereHas('company', fn (Builder $company) => $company->where('name', 'like', $this->term($this->practice))))
            ->when(trim($this->person) !== '', fn (Builder $query) => $query->whereHas('actor', fn (Builder $actor) => $actor->where(fn (Builder $match) => $match->where('name', 'like', $this->term($this->person))->orWhere('email', 'like', $this->term($this->person)))))
            ->when($this->date($this->from), fn (Builder $query, string $date) => $query->where('created_at', '>=', LocalTime::startOf($date)))
            ->when($this->date($this->until), fn (Builder $query, string $date) => $query->where('created_at', '<', LocalTime::endOf($date)))
            ->latest('id')->simplePaginate(25)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Audit log" description="Who changed what. Nothing in it can be changed or removed. Times are US Eastern." />

    <x-ui.toolbar data-tour="filters">
        <x-ui.field name="kind" label="What">
            <x-ui.select name="kind" wire:model.live="kind">
                <option value="">Everything</option>
                @foreach (AuditAction::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        <x-ui.field name="practice" label="Practice"><x-ui.input name="practice" type="search" wire:model.live.debounce.300ms="practice" /></x-ui.field>
        <x-ui.field name="person" label="Done by"><x-ui.input name="person" type="search" wire:model.live.debounce.300ms="person" /></x-ui.field>
        <x-ui.field name="from" label="From"><x-ui.input name="from" type="date" wire:model.live="from" /></x-ui.field>
        <x-ui.field name="until" label="Until"><x-ui.input name="until" type="date" wire:model.live="until" data-not-before="from" /></x-ui.field>
    </x-ui.toolbar>

    @if ($entries->isEmpty())
        <x-ui.empty-state title="Nothing found">Try other filters.</x-ui.empty-state>
    @else
        <x-ui.table caption="Audit log">
            <x-slot:head><th scope="col">When</th><th scope="col">What</th><th scope="col">Practice</th><th scope="col">Done by</th><th scope="col">Before</th><th scope="col">After</th></x-slot:head>
            @foreach ($entries as $entry)
                <tr wire:key="entry-{{ $entry->id }}">
                    <td class="whitespace-nowrap">{{ $entry->created_at->local()->format('M j, Y H:i') }}</td>
                    <td>{{ $entry->action->label() }}<span class="block text-xs text-empower-subtle">{{ $entry->subject_type }} {{ $entry->subject_id }}</span></td>
                    <td>{{ $entry->company->name ?? '–' }}</td>
                    <td>{{ $entry->actor->name ?? 'System' }}@if ($entry->ip !== null)<span class="block text-xs text-empower-subtle">{{ $entry->ip }}</span>@endif</td>
                    @foreach ([$entry->before, $entry->after] as $values)
                        <td class="max-w-xs text-xs break-words">@forelse ($values ?? [] as $name => $value)<span class="block"><span class="text-empower-subtle">{{ str($name)->replace('_', ' ') }}:</span> {{ is_string($value) || is_int($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</span>@empty –@endforelse</td>
                    @endforeach
                </tr>
            @endforeach
        </x-ui.table>
        {{ $entries->links() }}
    @endif
</div>
