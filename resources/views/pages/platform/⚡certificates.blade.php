<?php

use App\Modules\Certificates\Actions\ManageCertificateDesign;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Certificates\Models\CertificateSetting;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Certificate designs')] class extends Component
{
    use TrimsInput;

    public string $name = '';

    public string $standard = '';

    public bool $public = true;

    public string $notice = '';

    public function mount(): void
    {
        $settings = CertificateSetting::current();
        [$this->standard, $this->public] = [(string) $settings->standard_design_id, $settings->public_verification];
    }

    public function saveSettings(ManageCertificateDesign $manage): void
    {
        $this->authorizeAdmin();
        $this->trimInput('standard');
        $this->validate(['standard' => ['nullable', Rule::exists('certificate_designs', 'id')]]);
        $manage->changeSettings($this->public, $this->standard === '' ? null : (int) $this->standard, auth()->user());
        $this->notice = 'Saved.';
    }

    public function create(ManageCertificateDesign $manage): void
    {
        $this->authorizeAdmin();
        $design = $manage->create($this->name, auth()->user());
        $this->redirectRoute('platform.certificate', $design, navigate: true);
    }

    public function archive(int $designId, bool $archived, ManageCertificateDesign $manage): void
    {
        $this->authorizeAdmin();
        $manage->archive(CertificateDesign::query()->findOrFail($designId), $archived, auth()->user());
        $this->notice = $archived ? 'The design is archived.' : 'The design can be used again.';
    }

    public function delete(int $designId, ManageCertificateDesign $manage): void
    {
        $this->authorizeAdmin();
        $manage->delete(CertificateDesign::query()->findOrFail($designId), auth()->user());
        $this->notice = 'The design is deleted.';
    }

    private function authorizeAdmin(): void
    {
        $this->notice = '';
        $this->resetErrorBag();
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Certificates), 404);
    }

    public function render(): View
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Certificates), 404);
        $designs = CertificateDesign::query()->with('currentVersion')->withCount('courses')->orderBy('name')->get();

        return $this->view(['designs' => $designs, 'standardId' => CertificateSetting::current()->standard_design_id]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Certificate designs" description="What certificates look like, and who can check them.">
        <x-slot:actions><x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'design' })">New design</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @error('delete')
        <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
    @enderror

    @if ($designs->isEmpty())
        <x-ui.empty-state title="No designs yet">Certificates use the built-in Empower design until you create one.</x-ui.empty-state>
    @else
        <x-ui.table caption="Certificate designs">
            <x-slot:head><th scope="col">Name</th><th scope="col" class="num">Courses that chose it</th><th scope="col">Last changed</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($designs as $design)
                <tr wire:key="{{ $design->id }}">
                    <td>{{ $design->name }}</td>
                    <td class="num">{{ $design->courses_count }}</td>
                    <td class="whitespace-nowrap">{{ $design->currentVersion->created_at->local()->format('M j, Y') }}<span class="block text-xs text-empower-subtle">Version {{ $design->currentVersion->version }}</span></td>
                    <td>
                        @if ($design->archived_at !== null)
                            <x-ui.badge tone="neutral">Archived</x-ui.badge>
                        @elseif ($design->id === $standardId)
                            <x-ui.badge tone="success">Standard</x-ui.badge>
                        @else
                            <x-ui.badge tone="info">Can be chosen</x-ui.badge>
                        @endif
                    </td>
                    <td>
                        <div class="flex justify-end gap-2">
                            <x-ui.button variant="ghost" :href="route('platform.certificate', $design)" wire:navigate>Edit<span class="sr-only"> {{ $design->name }}</span></x-ui.button>
                            @if ($design->archived_at === null)
                                <x-ui.button variant="ghost" wire:click="archive({{ $design->id }}, true)" wire:confirm="Archive this design? Courses that use it give the standard design from now on. Certificates already issued keep their look.">Archive<span class="sr-only"> {{ $design->name }}</span></x-ui.button>
                            @else
                                <x-ui.button variant="ghost" wire:click="archive({{ $design->id }}, false)">Restore<span class="sr-only"> {{ $design->name }}</span></x-ui.button>
                            @endif
                            @if ($design->courses_count === 0 && $design->id !== $standardId)
                                <x-ui.button variant="ghost" wire:click="delete({{ $design->id }})" wire:confirm.danger="Delete the design {{ $design->name }} for good? This works only if no certificate was issued with it.">Delete<span class="sr-only"> {{ $design->name }}</span></x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    <x-ui.card data-tour="settings" title="Settings">
        <form wire:submit="saveSettings" class="grid items-start gap-x-8 gap-y-4 md:grid-cols-2">
            <x-ui.field name="standard" label="Standard design" hint="For every course that has not chosen its own. Certificates already issued keep their look.">
                <x-ui.select name="standard" wire:model="standard">
                    <option value="">Built-in Empower design</option>
                    @foreach ($designs as $design)
                        @if ($design->archived_at === null || $design->id === $standardId)
                            <option value="{{ $design->id }}">{{ $design->name }}{{ $design->archived_at === null ? '' : ' (archived)' }}</option>
                        @endif
                    @endforeach
                </x-ui.select>
            </x-ui.field>
            <div class="md:pt-6.5">
                <x-ui.choice wire:model="public" title="Anyone who has the number can check a certificate without signing in" text="The check shows the name, course, practice and date that are on the certificate. When this is off, people sign in first." />
            </div>
            <div class="md:col-span-2"><x-ui.button type="submit">Save settings</x-ui.button></div>
        </form>
    </x-ui.card>

    <x-ui.modal name="design" title="New design" submit="create">
        <x-ui.field name="name" label="Name" hint="Only Super Admins and Practice Admins see it." required><x-ui.input name="name" wire:model="name" maxlength="100" /></x-ui.field>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'design' })">Cancel</x-ui.button>
            <x-ui.button type="submit">Create design</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
