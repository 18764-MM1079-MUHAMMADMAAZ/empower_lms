<?php

use App\Modules\Banners\Actions\ManageBanner;
use App\Modules\Banners\Models\Banner;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\PictureInspector;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Layout('layouts::portal'), Title('Banners')] class extends Component
{
    use WithFileUploads;

    /** Null while a new banner is being made. */
    #[Locked]
    public ?int $bannerId = null;

    public string $name = '';

    public string $description = '';

    public string $link = '';

    public bool $isShown = true;

    /** @var TemporaryUploadedFile|null */
    public $picture = null;

    public string $notice = '';

    public function create(): void
    {
        $this->authorizeAdmin();
        $this->reset('bannerId', 'name', 'description', 'link', 'isShown', 'picture');
        $this->dispatch('open-modal', name: 'banner');
    }

    public function edit(int $bannerId): void
    {
        $this->authorizeAdmin();
        $banner = Banner::query()->findOrFail($bannerId);
        [$this->bannerId, $this->name, $this->description, $this->link, $this->isShown] = [$banner->id, $banner->name, $banner->description, (string) $banner->link, $banner->is_shown];
        $this->reset('picture');
        $this->dispatch('open-modal', name: 'banner');
    }

    public function save(ManageBanner $manage): void
    {
        $this->authorizeAdmin();
        $banner = $this->bannerId === null ? null : Banner::query()->findOrFail($this->bannerId);
        $manage->save($banner, $this->name, $this->description, $this->link, $this->isShown, $this->picture instanceof TemporaryUploadedFile ? $this->picture : null, auth()->user());
        $this->reset('picture');
        $this->notice = $this->isShown ? 'Saved. Learners see the banner above their courses.' : 'Saved. Learners do not see the banner while it is hidden.';
        $this->dispatch('close-modal', name: 'banner');
    }

    public function show(int $bannerId, bool $isShown, ManageBanner $manage): void
    {
        $this->authorizeAdmin();
        $manage->show(Banner::query()->findOrFail($bannerId), $isShown, auth()->user());
        $this->notice = $isShown ? 'Learners see the banner now.' : 'The banner is hidden.';
    }

    public function moveUp(int $bannerId, ManageBanner $manage): void
    {
        $this->authorizeAdmin();
        $manage->moveUp(Banner::query()->findOrFail($bannerId), auth()->user());
    }

    public function delete(int $bannerId, ManageBanner $manage): void
    {
        $this->authorizeAdmin();
        $manage->delete(Banner::query()->findOrFail($bannerId), auth()->user());
        $this->notice = 'The banner is deleted.';
    }

    private function authorizeAdmin(): void
    {
        $this->notice = '';
        $this->resetErrorBag();
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Banners), 404);
    }

    public function render(): View
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Banners), 404);

        return $this->view(['banners' => Banner::query()->inOrder()->get()]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="Banners" description="Pictures above the courses on every learner's My training page.">
        <x-slot:actions><x-ui.button wire:click="create">New banner</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @if ($banners->isEmpty())
        <x-ui.empty-state title="No banners yet">Learners see only their courses until you add one.</x-ui.empty-state>
    @else
        <x-ui.table caption="Banners">
            <x-slot:head><th scope="col">Picture</th><th scope="col">Name</th><th scope="col">Last changed</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($banners as $banner)
                <tr wire:key="{{ $banner->id }}">
                    <td class="w-64"><img src="{{ $banner->pictureUrl() }}" alt="" width="{{ $banner->width }}" height="{{ $banner->height }}" class="h-auto w-56 min-w-40 rounded"></td>
                    <td><span class="font-medium">{{ $banner->name }}</span>@if ($banner->link !== null)<span class="block text-xs break-all text-empower-subtle">{{ $banner->link }}</span>@endif</td>
                    <td class="whitespace-nowrap">{{ $banner->updated_at->local()->format('M j, Y') }}</td>
                    <td><x-ui.badge :tone="$banner->is_shown ? 'success' : 'neutral'">{{ $banner->is_shown ? 'Shown' : 'Hidden' }}</x-ui.badge></td>
                    <td>
                        <div class="flex justify-end gap-2">
                            @unless ($loop->first)<x-ui.button variant="ghost" wire:click="moveUp({{ $banner->id }})">Move up<span class="sr-only"> {{ $banner->name }}</span></x-ui.button>@endunless
                            <x-ui.button variant="ghost" wire:click="edit({{ $banner->id }})">Edit<span class="sr-only"> {{ $banner->name }}</span></x-ui.button>
                            <x-ui.button variant="ghost" wire:click="show({{ $banner->id }}, {{ $banner->is_shown ? 'false' : 'true' }})">{{ $banner->is_shown ? 'Hide' : 'Show' }}<span class="sr-only"> {{ $banner->name }}</span></x-ui.button>
                            <x-ui.button variant="ghost" wire:click="delete({{ $banner->id }})" wire:confirm.danger="Delete this banner and its picture? To take it away only for a while, hide it instead.">Delete<span class="sr-only"> {{ $banner->name }}</span></x-ui.button>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <p class="text-sm text-empower-subtle">Learners see one banner at a time, in this order. With more than one it becomes a slider that moves on every 7 seconds.</p>
    @endif

    <x-ui.modal name="banner" :title="$bannerId === null ? 'New banner' : 'Edit banner'" submit="save" isWide>
        <div class="grid items-start gap-x-6 gap-y-4 md:grid-cols-2">
            <x-ui.field name="name" label="Name" hint="Only Super Admins see it." required><x-ui.input name="name" wire:model="name" maxlength="100" /></x-ui.field>
            <x-ui.field name="link" label="Link" hint="Optional. Opens in a new tab when someone selects the banner."><x-ui.input name="link" type="url" wire:model="link" maxlength="500" placeholder="https://" /></x-ui.field>
            <x-ui.field name="picture" :label="$bannerId === null ? 'Picture' : 'New picture'" :hint="($bannerId === null ? '' : 'Leave empty to keep the picture. ').'JPG or PNG, up to '.PictureInspector::MAX_MEGABYTES.' MB. At least '.number_format(ManageBanner::MIN_WIDTH).' pixels wide and three times as wide as high; 2800 by 788 is a good size.'" :required="$bannerId === null">
                <x-ui.input name="picture" type="file" wire:model="picture" wire:key="picture-{{ $bannerId ?? 'new' }}-{{ $banners->count() }}" accept="image/jpeg,image/png" :data-max-mb="PictureInspector::MAX_MEGABYTES" />
                <span wire:loading wire:target="picture" class="text-xs text-empower-subtle">Uploading…</span>
            </x-ui.field>
            <x-ui.field name="description" label="What the picture says" hint="Read aloud to people who cannot see it. Repeat the text that is in the picture." required><x-ui.textarea name="description" rows="3" maxlength="500" wire:model="description" /></x-ui.field>
        </div>
        <x-ui.choice wire:model="isShown" title="Show it to learners" />
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'banner' })">Cancel</x-ui.button>
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="picture, save">Save banner</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
