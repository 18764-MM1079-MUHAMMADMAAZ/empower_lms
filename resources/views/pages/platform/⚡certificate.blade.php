<?php

use App\Modules\Certificates\Actions\ManageCertificateDesign;
use App\Modules\Certificates\Data\CertificateLayout;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Certificates\Models\CertificateDesignVersion;
use App\Support\PictureInspector;
use App\Modules\Certificates\Services\CertificatePdf;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts::portal'), Title('Certificate design')] class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $designId;

    /** The version that is being edited. A newer one means that someone else has saved. */
    #[Locked]
    public int $versionId;

    public string $name = '';

    public string $paper = 'letter';

    public string $orientation = 'landscape';

    /** @var list<array<string, mixed>> */
    public array $elements = [];

    public $background = null;

    public bool $withoutBackground = false;

    public string $notice = '';

    public function mount(int $design): void
    {
        $record = CertificateDesign::query()->with('currentVersion')->findOrFail($design);
        [$this->designId, $this->name] = [$record->id, $record->name];
        $this->show($record->currentVersion);
    }

    public function save(ManageCertificateDesign $manage): void
    {
        $design = $this->design();
        $picture = $this->withoutBackground ? false : $this->background;
        $this->show($manage->save($design, $this->versionId, $this->name, $this->layout(), $picture, auth()->user()));
        $this->reset('background', 'withoutBackground');
        $this->name = trim($this->name);
        $this->notice = 'Saved. Certificates issued from now on have this look.';
        $this->dispatch('design-saved', background: $this->backgroundUrl());
    }

    /** Shows what is on the screen, also when it is not saved yet. */
    public function preview(CertificatePdf $pdf, PictureInspector $inspector): StreamedResponse
    {
        $this->design();
        $layout = $this->layout();
        $version = $this->version();

        [$picture, $mime] = match (true) {
            $this->withoutBackground => [null, null],
            $this->background !== null => [$this->background->get(), $inspector->inspect($this->background, 'background')['mime']],
            $version->background_path !== null => [Storage::disk(CertificatePdf::DISK)->get($version->background_path), $version->background_mime],
            default => [null, null],
        };
        $content = $pdf->sample($layout, $picture, $mime);

        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, 'Certificate preview.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function updatedBackground(PictureInspector $inspector): void
    {
        $this->design();

        if ($this->background === null) {
            return;
        }

        try {
            $inspector->inspect($this->background, 'background');
            $this->withoutBackground = false;
        } catch (Throwable $e) {
            $this->reset('background');
            $this->dispatch('background-refused', background: $this->withoutBackground ? null : $this->backgroundUrl());

            throw $e;
        }
    }

    private function show(CertificateDesignVersion $version): void
    {
        $layout = $version->layout();
        [$this->versionId, $this->paper, $this->orientation, $this->elements] = [$version->id, $layout->paper, $layout->orientation, $layout->elements];
    }

    private function layout(): CertificateLayout
    {
        return CertificateLayout::from(['paper' => $this->paper, 'orientation' => $this->orientation, 'elements' => $this->elements]);
    }

    private function version(): CertificateDesignVersion
    {
        return CertificateDesignVersion::query()->where('certificate_design_id', $this->designId)->findOrFail($this->versionId);
    }

    private function backgroundUrl(): ?string
    {
        $version = $this->version();

        return $version->background_path === null ? null : route('platform.certificate.background', $version);
    }

    /** Every action starts here. */
    private function design(): CertificateDesign
    {
        $this->notice = '';
        $this->resetErrorBag();
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Certificates), 404);

        return CertificateDesign::query()->findOrFail($this->designId);
    }

    public function render(): View
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Certificates), 404);

        return $this->view(['design' => CertificateDesign::query()->findOrFail($this->designId), 'backgroundUrl' => $this->backgroundUrl()]);
    }
};
?>

@php($control = 'w-full rounded-lg border border-empower-field bg-white px-2.5 py-2 text-sm sm:py-1.5 text-empower-text')

<div class="flex flex-col gap-6">
    <x-ui.page-header :title="$design->name" description="Drag the texts to their place. Select one to change it.">
        <x-slot:actions><x-ui.button variant="secondary" :href="route('platform.certificates')" wire:navigate>All designs</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    @if ($design->archived_at !== null)
        <x-ui.alert tone="warning">This design is archived. Courses give the standard design instead.</x-ui.alert>
    @endif

    @if ($notice !== '')
        <x-ui.alert tone="success">{{ $notice }}</x-ui.alert>
    @endif

    @if ($errors->isNotEmpty())
        <x-ui.alert tone="danger" title="This needs a change first">
            <ul class="list-disc pl-5">
                @foreach (array_unique($errors->all()) as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    {{-- Everything in here happens in the browser until a button at the bottom is used. --}}
    <div wire:ignore class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]"
        x-data="{
            elements: $wire.entangle('elements'),
            paper: $wire.entangle('paper'),
            orientation: $wire.entangle('orientation'),
            papers: @js(CertificateLayout::PAPERS),
            sample: @js(['{name}' => 'Alexandra Johnson', '{course}' => 'Sample Course', '{practice}' => 'Sample Practice', '{finished}' => now()->local()->format('F j, Y'), '{issued}' => now()->local()->format('F j, Y'), '{number}' => 'EMP-XXXXX-XXXXX', '{check_address}' => route('certificate.verify', 'EMP-XXXXX-XXXXX')]),
            fonts: { sans: '\'DejaVu Sans\', Verdana, sans-serif', serif: '\'DejaVu Serif\', Georgia, serif', times: '\'Times New Roman\', Times, serif' },
            picture: @js($backgroundUrl),
            chosen: null,
            drag: null,
            get page() { const [long, short] = this.papers[this.paper]; return this.orientation === 'landscape' ? { w: long, h: short } : { w: short, h: long } },
            get item() { return this.chosen === null ? null : this.elements[this.chosen] ?? null },
            filled(text) { return String(text ?? '').replace(/\{[a-z_]+\}/g, field => this.sample[field] ?? field) },
            place(item, x, y) {
                const inside = (value, most) => Math.round(Math.min(Math.max(value, 0), Math.max(most, 0)) * 2) / 2;
                item.x = inside(x, this.page.w - item.width);
                item.y = inside(y, this.page.h - 4);
            },
            look(item) {
                const w = this.page.w, h = this.page.h;
                return { left: item.x / w * 100 + '%', top: item.y / h * 100 + '%', width: item.width / w * 100 + '%', fontSize: item.size * 25.4 / 72 / w * 100 + 'cqw', fontFamily: this.fonts[item.font], fontWeight: item.bold ? 700 : 400, fontStyle: item.italic ? 'italic' : 'normal', color: item.color, textAlign: item.align };
            },
            start(event, index) {
                this.chosen = index;
                const item = this.elements[index];
                this.drag = { item, x: item.x, y: item.y, fromX: event.clientX, fromY: event.clientY, scale: this.page.w / this.$refs.page.clientWidth };
                event.currentTarget.setPointerCapture(event.pointerId);
            },
            move(event) {
                if (this.drag) { this.place(this.drag.item, this.drag.x + (event.clientX - this.drag.fromX) * this.drag.scale, this.drag.y + (event.clientY - this.drag.fromY) * this.drag.scale) }
            },
            nudge(event, index) {
                const step = event.shiftKey ? 5 : 0.5, by = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[event.key];
                if (by) { event.preventDefault(); this.place(this.elements[index], this.elements[index].x + by[0], this.elements[index].y + by[1]) }
            },
            add(text) {
                const width = Math.min(120, this.page.w);
                this.elements.push({ text, x: Math.round((this.page.w - width) / 2 * 2) / 2, y: Math.round(this.page.h / 2), width, size: 14, font: 'sans', bold: false, italic: false, color: '#173a59', align: 'center' });
                this.chosen = this.elements.length - 1;
            },
            remove() { this.elements.splice(this.chosen, 1); this.chosen = null },
            insert(field) {
                const area = this.$refs.text, at = area.selectionStart ?? this.item.text.length;
                this.item.text = this.item.text.slice(0, at) + field + this.item.text.slice(area.selectionEnd ?? at);
                area.focus();
            },
            choosePicture(event) {
                const file = event.target.files[0];
                if (file) { this.picture = URL.createObjectURL(file) }
            },
            clearPicture() { this.picture = null; this.$refs.file.value = ''; $wire.set('background', null, false); $wire.set('withoutBackground', true, false) },
        }"
        x-on:design-saved.window="picture = $event.detail.background; $refs.file.value = ''"
        x-on:background-refused.window="picture = $event.detail.background; $refs.file.value = ''">

        <div class="flex min-w-0 flex-col gap-3">
            <div x-ref="page" data-page class="relative w-full overflow-hidden rounded-lg border border-empower-field bg-white shadow-sm" style="container-type: inline-size" x-bind:style="{ aspectRatio: page.w + ' / ' + page.h }" x-on:pointerdown.self="chosen = null">
                <img x-show="picture" x-bind:src="picture ?? ''" x-on:pointerdown="chosen = null" draggable="false" alt="" class="absolute inset-0 size-full select-none">
                <template x-for="(item, index) in elements" x-bind:key="index">
                    <div role="button" tabindex="0" x-bind:style="look(item)" x-bind:aria-pressed="chosen === index" x-bind:aria-label="'Text ' + (index + 1) + ': ' + filled(item.text)"
                        x-on:pointerdown="start($event, index)" x-on:pointermove="move($event)" x-on:pointerup="drag = null" x-on:pointercancel="drag = null" x-on:focus="chosen = index" x-on:keydown="nudge($event, index)"
                        x-bind:class="chosen === index ? 'outline-2 outline-accent-dark' : 'outline-1 outline-transparent hover:outline-empower-field'"
                        class="absolute min-h-[1.2em] cursor-move touch-none leading-[1.2] break-words whitespace-pre-line outline-dashed select-none" x-text="filled(item.text)"></div>
                </template>
            </div>
            <p class="text-xs text-empower-subtle">With the keyboard: Tab to a text, then the arrow keys. Hold Shift for bigger steps. The PDF preview shows the exact letters and line breaks.</p>
        </div>

        <div class="flex flex-col gap-6">
            <x-ui.card title="Texts" aria-label="Text">
                <x-slot:actions>
                    <x-ui.button variant="secondary" x-on:click="add('New text')" x-bind:disabled="elements.length >= {{ CertificateLayout::MAX_ELEMENTS }}">Add text</x-ui.button>
                </x-slot:actions>
                <p x-show="! item" class="text-sm text-empower-subtle">Select a text on the certificate.</p>
                <template x-if="item">
                    <div class="flex flex-col gap-4">
                        <p class="-mb-1 text-xs font-medium text-empower-subtle" x-text="'Text ' + (chosen + 1) + ' of ' + elements.length"></p>
                        <label class="flex flex-col gap-1.5 text-sm font-medium">Words<textarea x-ref="text" x-model="item.text" rows="3" maxlength="500" class="{{ $control }} font-normal"></textarea></label>
                        <label class="flex flex-col gap-1.5 text-sm font-medium">Fill in for each certificate
                            <select x-on:change="insert($event.target.value); $event.target.value = ''" class="{{ $control }} font-normal">
                                <option value="">Insert…</option>
                                @foreach (CertificateLayout::FIELDS as $field => $label)
                                    <option value="{{ $field }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="grid grid-cols-2 gap-4">
                            <label class="flex flex-col gap-1.5 text-sm font-medium">Font
                                <select x-model="item.font" class="{{ $control }} font-normal">
                                    @foreach (CertificateLayout::FONTS as $font => $label)
                                        <option value="{{ $font }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="flex flex-col gap-1.5 text-sm font-medium">Size (points)<input type="number" min="5" max="100" step="0.5" x-model.number="item.size" class="{{ $control }} font-normal"></label>
                            <label class="flex flex-col gap-1.5 text-sm font-medium">Alignment
                                <select x-model="item.align" class="{{ $control }} font-normal"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select>
                            </label>
                            <label class="flex flex-col gap-1.5 text-sm font-medium">Color<input type="color" x-model="item.color" class="h-9.5 w-full sm:h-8.5 rounded-lg border border-empower-field bg-white p-1"></label>
                            <label class="flex flex-col gap-1.5 text-sm font-medium">From left (mm)<input type="number" min="0" max="297" step="0.5" x-model.number="item.x" class="{{ $control }} font-normal"></label>
                            <label class="flex flex-col gap-1.5 text-sm font-medium">From top (mm)<input type="number" min="0" max="297" step="0.5" x-model.number="item.y" class="{{ $control }} font-normal"></label>
                            <label class="flex flex-col gap-1.5 text-sm font-medium">Width (mm)<input type="number" min="5" max="297" step="0.5" x-model.number="item.width" class="{{ $control }} font-normal"></label>
                        </div>
                        <div class="flex flex-wrap gap-4 text-sm">
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="item.bold" class="size-4 accent-navy"> Bold</label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="item.italic" class="size-4 accent-navy"> Italic</label>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button variant="secondary" x-on:click="place(item, (page.w - item.width) / 2, item.y)">Center on page</x-ui.button>
                            <x-ui.button variant="ghost" x-on:click="remove()">Remove text</x-ui.button>
                        </div>
                    </div>
                </template>
            </x-ui.card>

            <x-ui.card title="Page">
                <div class="grid grid-cols-2 gap-4">
                    <label class="flex flex-col gap-1.5 text-sm font-medium">Paper<select x-model="paper" class="{{ $control }} font-normal"><option value="letter">Letter</option><option value="a4">A4</option></select></label>
                    <label class="flex flex-col gap-1.5 text-sm font-medium">Direction<select x-model="orientation" class="{{ $control }} font-normal"><option value="landscape">Landscape</option><option value="portrait">Portrait</option></select></label>
                </div>
                <label class="flex flex-col gap-1.5 text-sm font-medium">Background picture
                    <input type="file" id="background" x-ref="file" wire:model="background" data-max-mb="{{ PictureInspector::MAX_MEGABYTES }}" x-on:change="choosePicture($event)" accept="image/jpeg,image/png" class="{{ $control }} font-normal">
                    <x-ui.error name="background" />
                    <span class="text-xs font-normal text-empower-subtle">JPG or PNG, up to {{ PictureInspector::MAX_MEGABYTES }} MB. It is stretched over the whole page: logos, borders and signatures belong in it.</span>
                </label>
                <div x-show="picture"><x-ui.button variant="ghost" x-on:click="clearPicture()">Remove picture</x-ui.button></div>
            </x-ui.card>
        </div>
    </div>

    <x-ui.card class="xl:sticky xl:bottom-0 xl:z-10">
        <form wire:submit="save" class="flex flex-wrap items-start gap-x-4 gap-y-3">
            <x-ui.field name="name" label="Name of the design" required class="w-full sm:w-96"><x-ui.input name="name" wire:model="name" maxlength="100" /></x-ui.field>
            <div class="flex flex-wrap gap-2 sm:pt-6.5">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="background">Save design</x-ui.button>
                <x-ui.button variant="secondary" wire:click="preview" wire:loading.attr="disabled" wire:target="background">Preview as PDF</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
