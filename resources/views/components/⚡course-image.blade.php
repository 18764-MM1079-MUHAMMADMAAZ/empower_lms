<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Actions\ChangeCourseImage;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** The picture of a course of the open practice, or of a global one when no company is given. */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public int $courseId;

    /** Cut to size by the browser. */
    public $picture = null;

    /** As it was chosen. Only sent with a new picture. */
    public $original = null;

    public string $notice = '';

    /** @param  array<array-key, mixed>  $edits  how the picture was cut; ChangeCourseImage checks it */
    public function save(array $edits, string $basis, ChangeCourseImage $change): void
    {
        $course = $this->course();
        $this->validate(['picture' => ['required']], ['picture.required' => 'Choose a picture.']);
        abort_unless($this->picture instanceof TemporaryUploadedFile, 422);

        try {
            $change->save($course, $this->picture, $this->original instanceof TemporaryUploadedFile ? $this->original : null, $basis, $edits, auth()->user());
        } finally {
            $this->reset('picture', 'original');
        }

        $this->notice = 'The image is saved.';
        $this->dispatch('close-modal', name: 'course-image');
        $this->dispatch('course-changed');
    }

    public function remove(ChangeCourseImage $change): void
    {
        $change->remove($this->course(), auth()->user());
        $this->notice = 'The image is removed.';
        $this->dispatch('course-changed');
    }

    /** Every action starts here. */
    private function course(): Course
    {
        $this->notice = '';
        $this->resetErrorBag();

        return $this->find();
    }

    private function find(): Course
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId, PlatformPermission::Courses), 404);

        return Course::query()->where('owner_company_id', $this->companyId)->findOrFail($this->courseId);
    }

    public function render(): View
    {
        return $this->view(['course' => $this->find()]);
    }
};
?>

@php($hasOriginal = $course->image_original_path !== null)

{{-- The editor reads the data attributes each time it is opened: resources/js/picture-editor.js. --}}
<div id="image" class="scroll-mt-22" x-data="pictureEditor" data-width="{{ ChangeCourseImage::WIDTH }}" data-height="{{ ChangeCourseImage::HEIGHT }}" data-smallest="{{ implode(',', ChangeCourseImage::MIN_ORIGINAL) }}"
    data-original="{{ $hasOriginal ? route('course-image.original', [$course, 'v' => $course->imageVersion('image_original_path')]) : '' }}" data-basis="{{ $hasOriginal ? $course->imageVersion('image_original_path') : '' }}" data-edits="{{ json_encode($course->image_edits) }}">
    <x-ui.card data-tour="image" title="Image">
        <div class="grid items-center gap-5 sm:grid-cols-[16rem_minmax(0,1fr)]">
            <x-course-picture :$course class="w-full" />
            <div class="flex min-w-0 flex-col items-start gap-4">
                <p class="text-sm text-empower-subtle">{{ $course->image_path === null ? 'People see it in their training and on the page of the course. Without one they see this drawing, which follows the title.' : 'People see it in their training and on the page of the course.' }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button variant="secondary" x-on:click="openEditor()">{{ $course->image_path === null ? 'Add image' : 'Edit image' }}</x-ui.button>
                    @if ($course->image_path !== null)<x-ui.button variant="ghost" class="my-0!" wire:click="remove" wire:confirm.danger="Remove the image? People then see the course without one.">Remove</x-ui.button>@endif
                    <span role="status">@if ($notice !== '')<x-ui.badge tone="success">{{ $notice }}</x-ui.badge>@endif</span>
                </div>
            </div>
        </div>
    </x-ui.card>

    <x-ui.modal name="course-image" title="Course image" is-wide>
        <div wire:ignore class="contents">
            <input type="file" x-ref="file" accept="image/jpeg,image/png,image/webp" class="hidden" x-on:change="pick($event.target.files[0]); $event.target.value = ''" aria-label="Picture" tabindex="-1">

            <div x-show="! hasPicture" x-on:dragover.prevent="isOver = true" x-on:dragleave="isOver = false" x-on:drop.prevent="isOver = false; pick($event.dataTransfer.files[0])"
                x-bind:class="isOver ? 'border-navy bg-info-soft' : 'border-empower-field bg-page'" class="flex min-h-64 flex-col items-center justify-center gap-3 rounded-lg border border-dashed p-6 text-center">
                <p class="text-base font-semibold text-navy" x-text="isLoading ? 'Opening the picture…' : 'Drop a picture here'"></p>
                <p class="max-w-sm text-xs text-empower-subtle">JPG, PNG or WebP, up to 25 MB, at least {{ implode(' by ', ChangeCourseImage::MIN_ORIGINAL) }} pixels. A wide photo fits best.</p>
                <x-ui.button x-on:click="$refs.file.click()" x-bind:disabled="isLoading">Choose a picture</x-ui.button>
            </div>

            <div x-show="hasPicture" x-cloak class="grid items-start gap-5 md:grid-cols-[minmax(0,1fr)_14rem]">
                <div class="flex min-w-0 flex-col gap-3">
                    <div class="relative overflow-hidden rounded-lg border border-empower-border bg-page">
                        <canvas x-ref="canvas" width="{{ ChangeCourseImage::WIDTH }}" height="{{ ChangeCourseImage::HEIGHT }}" tabindex="0" role="img" aria-label="Your picture as people will see it. Arrow keys move it, plus and minus zoom."
                            class="block aspect-video w-full cursor-grab touch-none active:cursor-grabbing focus-visible:-outline-offset-2"
                            x-on:pointerdown="grab($event)" x-on:pointermove="drag($event)" x-on:pointerup="release($event)" x-on:pointercancel="release($event)" x-on:wheel.prevent="zoomBy($event.deltaY < 0 ? 1.06 : 1 / 1.06)" x-on:keydown="key($event)"></canvas>
                        {{-- Thirds, while something moves. --}}
                        <div aria-hidden="true" x-bind:class="isMoving ? 'opacity-100' : 'opacity-0'" class="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3 transition-opacity">
                            @for ($i = 0; $i < 9; $i++)<span class="border border-white/50"></span>@endfor
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center">
                            <x-ui.icon-button icon="turn-left" label="Turn left" x-on:click="turn(-1)" />
                            <x-ui.icon-button icon="turn-right" label="Turn right" x-on:click="turn(1)" />
                            <x-ui.icon-button icon="mirror" label="Mirror" x-on:click="mirror()" />
                        </div>
                        <x-ui.button variant="secondary" is-small x-on:click="$refs.file.click()">Choose another picture</x-ui.button>
                    </div>
                    <p class="text-xs text-empower-subtle">Drag the picture to move it. Zoom with the mouse wheel, two fingers or the slider.</p>
                </div>

                <div class="flex flex-col gap-5">
                    @foreach ([
                        'Crop' => [['zoom', 'Zoom', 1, 5, 0.01, "Math.round(edits.zoom * 100) + '%'"], ['angle', 'Straighten', -15, 15, 0.5, "edits.angle + '°'"]],
                        'Color' => [['brightness', 'Brightness', -50, 50, 1, 'edits.brightness'], ['contrast', 'Contrast', -50, 50, 1, 'edits.contrast'], ['saturation', 'Saturation', -100, 100, 1, 'edits.saturation']],
                    ] as $group => $sliders)
                        <fieldset class="flex flex-col gap-3">
                            <legend class="mb-2 text-sm font-semibold text-navy">{{ $group }}</legend>
                            @foreach ($sliders as [$name, $label, $min, $max, $step, $value])
                                <label class="flex flex-col gap-1 text-xs">
                                    <span class="flex justify-between"><span class="font-medium">{{ $label }}</span><span class="text-empower-subtle tabular-nums" x-text="{{ $value }}"></span></span>
                                    <input type="range" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" x-model.number="edits.{{ $name }}" class="h-6 w-full accent-navy disabled:opacity-50"
                                        @if ($name === 'zoom') x-effect="$el.max = maxZoom; $el.value = edits.zoom" x-bind:disabled="maxZoom === 1" @endif @if ($group === 'Crop') x-on:input="showThirds()" @endif>
                                </label>
                            @endforeach
                            @if ($group === 'Crop')<x-ui.choice x-model="edits.isWhole" x-on:change="edits.zoom = 1" title="Show the whole picture" text="A soft copy of it fills the sides." />@endif
                        </fieldset>
                    @endforeach
                    <div><x-ui.button variant="secondary" is-small x-on:click="reset()" x-bind:disabled="isUnchanged()">Undo all changes</x-ui.button></div>
                </div>
            </div>
            <p role="alert" x-show="problem !== ''" x-text="problem" class="text-sm font-medium text-danger"></p>
        </div>
        <x-ui.error name="picture" class="text-sm" />
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'course-image' })">Cancel</x-ui.button>
            <x-ui.button x-on:click="store()" x-bind:disabled="! hasPicture || isSaving"><span x-text="isSaving ? 'Saving…' : 'Save image'">Save image</span></x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</div>
