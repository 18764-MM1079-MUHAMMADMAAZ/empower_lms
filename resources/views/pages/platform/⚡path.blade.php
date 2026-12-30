<?php

use App\Modules\Paths\Models\LearningPath;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Learning path')] class extends Component
{
    #[Locked]
    public int $pathId;

    public function mount(LearningPath $path): void
    {
        $this->pathId = $path->id;
    }

    /** The title may be new. */
    #[On('path-saved')]
    public function refreshTitle(): void {}

    public function render(PlatformAccess $platform): View
    {
        abort_unless($platform->allows(auth()->user(), PlatformPermission::Paths), 404);

        return $this->view(['path' => LearningPath::query()->whereNull('owner_company_id')->findOrFail($this->pathId)]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$path->title" description="A learning path that Empower offers to practices.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.paths')" wire:navigate>All global paths</x-ui.button></x-slot:actions>
    </x-ui.page-header>
    <livewire:path-editor :path-id="$path->id" />
</div>
