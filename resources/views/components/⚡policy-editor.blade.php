<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Policies\Actions\ManagePolicy;
use App\Modules\Policies\Models\Policy;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Edits a policy of the open practice, or one of Empower when no company is given. */
new class extends Component
{
    use TrimsInput;
    use WithFileUploads;

    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public int $policyId;

    public string $title = '';

    public string $body = '';

    public $file = null;

    public bool $withoutFile = false;

    /** Whether everyone confirms again after a change. */
    public bool $asksAgain = true;

    public string $notice = '';

    public function mount(): void
    {
        $policy = $this->policy();
        [$this->title, $this->body] = [$policy->title, (string) $policy->body];
    }

    public function save(ManagePolicy $manage): void
    {
        $this->store($manage);
        $this->notice = 'Saved. People see it once you publish it.';
    }

    /** Saves first, so that what is on the screen is what people read. */
    public function publish(ManagePolicy $manage): void
    {
        $this->store($manage);
        $manage->publish($this->policy(), $this->asksAgain, auth()->user());
        $this->asksAgain = true;
        $this->notice = 'Published. People can read and confirm it now.';
        $this->dispatch('policy-saved');
    }

    public function archive(ManagePolicy $manage): void
    {
        $manage->archive($this->policy(), auth()->user());
        $this->dispatch('policy-saved');
    }

    public function delete(ManagePolicy $manage): void
    {
        $manage->delete($this->policy(), auth()->user());
        $this->redirectRoute($this->companyId === null ? 'platform.policies' : 'company.policies', navigate: true);
    }

    private function store(ManagePolicy $manage): void
    {
        $policy = $this->policy();
        $this->trimInput('title');
        $this->validate(['title' => ['required', 'string', 'max:255']]);
        $manage->save($policy, $this->title, $this->body, $this->file instanceof TemporaryUploadedFile ? $this->file : ($this->withoutFile ? false : null), auth()->user());
        $this->reset('file', 'withoutFile');
        $this->dispatch('policy-saved');
    }

    /** Every action starts here, with the check that belongs to the scope. */
    private function policy(): Policy
    {
        $this->notice = '';
        $this->resetErrorBag();
        $this->authorizeScope();

        return Policy::query()->where('owner_company_id', $this->companyId)->findOrFail($this->policyId);
    }

    private function authorizeScope(): void
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Policies), 404);
    }

    public function render(): View
    {
        $this->authorizeScope();
        $policy = Policy::query()->where('owner_company_id', $this->companyId)->findOrFail($this->policyId);

        return $this->view(['policy' => $policy, 'current' => $policy->current(), 'hasChanges' => $policy->isAheadOfPeople()]);
    }
};
?>

<div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <x-ui.card data-tour="text" title="Policy">
        <form wire:submit="save" class="flex flex-col gap-5">
            <x-ui.field name="title" label="Title" required><x-ui.input name="title" wire:model="title" maxlength="255" /></x-ui.field>
            <div class="flex flex-col gap-1.5">
                <p class="text-sm font-medium">Text</p>
                <x-rich-text model="body" label="Text of the policy" />
                <x-ui.error name="body" />
            </div>
            <x-ui.field name="file" :label="$policy->file_path === null ? 'PDF' : 'New PDF'" :hint="'Instead of the text, or with it. Up to '.LessonType::Pdf->maxMegabytes().' MB.'">
                <x-ui.input name="file" type="file" wire:model="file" wire:key="file-{{ md5((string) $policy->file_path) }}" accept=".pdf" :data-max-mb="LessonType::Pdf->maxMegabytes()" />
                <span wire:loading wire:target="file" class="text-xs text-empower-subtle">Uploading…</span>
            </x-ui.field>
            @if ($policy->file_path !== null)
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                    <a href="{{ route('policy-draft', $policy) }}" target="_blank" class="font-medium break-all text-accent-dark hover:underline">{{ $policy->file_name }}</a>
                    <x-ui.choice wire:model="withoutFile" title="Take the PDF away" />
                </div>
            @endif
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="file, save, publish">Save draft</x-ui.button>
                <span wire:dirty wire:target="title, body"><x-ui.badge tone="warning">Not saved yet</x-ui.badge></span>
                <span role="status" wire:dirty.remove wire:target="title, body">@if ($notice !== '')<x-ui.badge tone="success">{{ $notice }}</x-ui.badge>@endif</span>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card data-tour="publish" title="Publish" class="xl:sticky xl:top-22">
        <x-slot:actions><x-ui.badge :tone="$policy->status->tone()">{{ $policy->status->label() }}</x-ui.badge></x-slot:actions>
        <p class="text-sm">{{ match ($policy->status) {
            CourseStatus::Draft => 'Only admins see this policy. After you publish it, '.($companyId === null ? 'everyone in every practice' : 'everyone in your practice').' is asked to read and confirm it.',
            CourseStatus::Published => $companyId === null ? 'The people of every practice are asked to confirm it, also those who join later.' : 'Your people are asked to confirm it, also those who join later.',
            CourseStatus::Archived => 'Nobody is asked to confirm it any more. The confirmations are kept.',
        } }}</p>
        @if ($current !== null)
            <p class="text-xs text-empower-subtle">Version {{ $current->number }}, published on {{ $current->published_at->local()->format('M j, Y') }}. @if ($hasChanges)You have changed it since; people do not see that yet.@endif</p>
            @if ($policy->status === CourseStatus::Published)<x-ui.choice wire:model="asksAgain" title="Everyone confirms the new version" text="Untick it after a small correction, such as a typing mistake." />@endif
        @endif
        @error('status')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
        <div class="flex flex-wrap gap-2">
            <x-ui.button wire:click="publish" wire:loading.attr="disabled" wire:target="file, save, publish" wire:confirm="{{ $current === null ? 'Publish this policy? '.($companyId === null ? 'Everyone in every practice' : 'Everyone in your practice').' gets an email that asks them to read it.' : 'Publish what is on the screen? People read this text from now on.' }}">{{ match ($policy->status) { CourseStatus::Draft => 'Publish', CourseStatus::Published => 'Publish new version', CourseStatus::Archived => 'Publish again' } }}</x-ui.button>
            @if ($policy->status === CourseStatus::Published)<x-ui.button variant="secondary" wire:click="archive" wire:confirm="Archive this policy? Nobody is asked to confirm it any more. The confirmations are kept.">Archive</x-ui.button>@endif
            @if ($current === null)<x-ui.button variant="ghost" wire:click="delete" wire:confirm.danger="Delete this draft?">Delete</x-ui.button>@endif
        </div>
    </x-ui.card>
</div>
