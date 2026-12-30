<?php

use App\Modules\Companies\Actions\ChangeCompanyLogo;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\PictureInspector;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** The logo of a practice, for its own admins and for platform admins. */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $companyId;

    public $picture = null;

    public string $notice = '';

    public function save(ChangeCompanyLogo $change): void
    {
        $company = $this->company();
        $this->validate(['picture' => ['required']], ['picture.required' => 'Choose a picture.']);
        $change->handle($company, $this->picture instanceof TemporaryUploadedFile ? $this->picture : null, auth()->user());
        $this->reset('picture');
        $this->notice = 'The logo is saved.';
    }

    public function remove(ChangeCompanyLogo $change): void
    {
        $change->handle($this->company(), null, auth()->user());
        $this->notice = 'The logo is removed.';
    }

    /** Every action starts here. */
    private function company(): Company
    {
        $this->notice = '';
        $this->resetErrorBag();
        $this->authorizeScope();

        return Company::query()->findOrFail($this->companyId);
    }

    private function authorizeScope(): void
    {
        if (app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Companies)) {
            return;
        }

        // The practice was switched in another tab: this page is out of date.
        abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        abort_unless(app(ChangeCompanyLogo::class)->mayChange(auth()->user(), $this->companyId), 404);
    }

    public function render(): View
    {
        $this->authorizeScope();

        return $this->view(['company' => Company::query()->findOrFail($this->companyId)]);
    }
};
?>

<div>
    <x-ui.card data-tour="logo" title="Practice logo">
        <div role="status">@if ($notice !== '')<x-ui.alert tone="success">{{ $notice }}</x-ui.alert>@endif</div>
        <div class="grid items-start gap-6 md:grid-cols-[16rem_minmax(0,1fr)]">
            <div class="flex h-32 items-center justify-center rounded-lg border border-empower-border bg-white p-4">
                @if ($company->logo_path !== null)
                    <img src="{{ $company->logoUrl() }}" alt="Logo of {{ $company->name }}" class="max-h-full max-w-full object-contain">
                @else
                    <p class="text-sm text-empower-subtle">No logo yet</p>
                @endif
            </div>
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-ui.field name="picture" :label="$company->logo_path === null ? 'Picture' : 'New picture'" :hint="'JPG or PNG, up to '.PictureInspector::MAX_MEGABYTES.' MB. A wide logo on a white or clear background looks best; 600 by 200 pixels is a good size.'">
                    <x-ui.input name="picture" type="file" wire:model="picture" wire:key="picture-{{ md5((string) $company->logo_path) }}" accept="image/jpeg,image/png" :data-max-mb="PictureInspector::MAX_MEGABYTES" />
                    <span wire:loading wire:target="picture" class="text-xs text-empower-subtle">Uploading…</span>
                </x-ui.field>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="picture, save">Save logo</x-ui.button>
                    @if ($company->logo_path !== null)<x-ui.button variant="ghost" wire:click="remove" wire:confirm.danger="Remove the logo? Your people then see only the Empower logo.">Remove logo</x-ui.button>@endif
                </div>
            </form>
        </div>
        <p class="border-t border-empower-border pt-4 text-sm text-empower-subtle">People of the practice see it at the top of every page, next to the Empower logo. Certificates carry only Empower.</p>
    </x-ui.card>
</div>
