<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Actions\ManageContent;
use App\Modules\Courses\Data\LessonDraft;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Quizzes\Services\QuizWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Sections and lessons of a course of the open practice, or of a global one when no company is given. */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public int $courseId;

    public string $newSection = '';

    #[Locked]
    public ?int $renaming = null;

    public string $sectionTitle = '';

    #[Locked]
    public bool $isEditing = false;

    #[Locked]
    public ?int $lessonId = null;

    public string $section = '';

    public string $type = 'text';

    public string $lessonTitle = '';

    public bool $required = true;

    public string $body = '';

    public string $videoUrl = '';

    public $file = null;

    /** @var array<string, mixed> see QuizWriter::form() */
    public array $quiz = [];

    public function addSection(ManageContent $content): void
    {
        $course = $this->course();
        $this->validate(['newSection' => ['required', 'string', 'max:255']], attributes: ['newSection' => 'title']);
        $content->addSection($course, $this->newSection, auth()->user());
        $this->reset('newSection');
    }

    public function rename(int $sectionId): void
    {
        $section = $this->section($sectionId);
        [$this->renaming, $this->sectionTitle] = [$section->id, $section->title];
    }

    public function saveSection(ManageContent $content): void
    {
        $section = $this->section((int) $this->renaming);
        $this->validate(['sectionTitle' => ['required', 'string', 'max:255']], attributes: ['sectionTitle' => 'title']);
        $content->renameSection($section, $this->sectionTitle, auth()->user());
        $this->reset('renaming', 'sectionTitle');
    }

    public function stopRenaming(): void
    {
        $this->reset('renaming', 'sectionTitle');
        $this->resetErrorBag();
    }

    public function moveSection(int $sectionId, int $step, ManageContent $content): void
    {
        $content->moveSection($this->section($sectionId), $step, auth()->user());
    }

    public function removeSection(int $sectionId, ManageContent $content): void
    {
        $content->removeSection($this->section($sectionId), auth()->user());
    }

    public function newLesson(int $sectionId): void
    {
        $section = $this->section($sectionId);
        $this->closeLesson();
        $this->section = (string) $section->id;
        $this->quiz = app(QuizWriter::class)->form(null);
        $this->isEditing = true;
    }

    public function editLesson(int $lessonId): void
    {
        $lesson = $this->lesson($lessonId);
        $this->closeLesson();
        $this->lessonId = $lesson->id;
        $this->section = (string) $lesson->course_section_id;
        $this->type = $lesson->type->value;
        $this->lessonTitle = $lesson->title;
        $this->required = $lesson->is_required;
        $this->body = (string) $lesson->body;
        $this->videoUrl = (string) $lesson->videoLink()?->pageUrl();
        $this->quiz = $lesson->type === LessonType::Quiz ? app(QuizWriter::class)->form($lesson->quiz()->firstOrFail()) : [];
        $this->isEditing = true;
    }

    public function closeLesson(): void
    {
        $this->reset('isEditing', 'lessonId', 'section', 'type', 'lessonTitle', 'required', 'body', 'videoUrl', 'file', 'quiz');
        $this->resetErrorBag();
    }

    public function saveLesson(ManageContent $content): void
    {
        $this->course();
        $lesson = $this->lessonId === null ? null : $this->lesson($this->lessonId);
        $this->validate([
            'lessonTitle' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(LessonType::class)],
            'section' => ['required', 'integer'],
        ], attributes: ['lessonTitle' => 'title']);
        $upload = $this->file instanceof TemporaryUploadedFile ? $this->file : null;

        $content->saveLesson($this->section((int) $this->section), $lesson, new LessonDraft(
            type: LessonType::from($this->type),
            title: $this->lessonTitle,
            isRequired: $this->required,
            body: $this->body,
            videoUrl: $this->videoUrl,
            file: $upload,
            quiz: $this->quiz,
        ), auth()->user());
        rescue(fn () => $upload?->delete());
        $this->closeLesson();
    }

    public function moveLesson(int $lessonId, int $step, ManageContent $content): void
    {
        $content->moveLesson($this->lesson($lessonId), $step, auth()->user());
    }

    public function removeLesson(int $lessonId, ManageContent $content): void
    {
        $content->removeLesson($this->lesson($lessonId), auth()->user());
        $this->closeLesson();
    }

    public function addQuestion(QuizWriter $quizzes): void
    {
        $this->quiz['questions'][] = $quizzes->emptyQuestion();
    }

    public function removeQuestion(int $index): void
    {
        $this->changeQuestions(function (array $questions) use ($index): array {
            unset($questions[$index]);

            return $questions;
        });
    }

    public function moveQuestion(int $index, int $step): void
    {
        $this->changeQuestions(function (array $questions) use ($index, $step): array {
            $to = $index + ($step < 0 ? -1 : 1);

            if (isset($questions[$index], $questions[$to])) {
                [$questions[$index], $questions[$to]] = [$questions[$to], $questions[$index]];
            }

            return $questions;
        });
    }

    public function addOption(int $index): void
    {
        $this->changeQuestions(function (array $questions) use ($index): array {
            if (isset($questions[$index])) {
                $questions[$index]['options'][] = '';
            }

            return $questions;
        });
    }

    public function removeOption(int $index, int $option): void
    {
        $this->changeQuestions(function (array $questions) use ($index, $option): array {
            if (isset($questions[$index]['options'][$option])) {
                $question = $questions[$index];
                unset($question['options'][$option]);
                // The marks go with their answers, which move up by one.
                $moved = fn (string $right): ?string => match (true) {
                    (int) $right === $option => null,
                    (int) $right > $option => (string) ((int) $right - 1),
                    default => $right,
                };
                $question['options'] = array_values($question['options']);
                $question['one'] = $question['one'] === '' ? '' : (string) $moved($question['one']);
                $question['many'] = array_values(array_filter(array_map($moved, $question['many']), fn (?string $right): bool => $right !== null));
                $questions[$index] = $question;
            }

            return $questions;
        });
    }

    private function changeQuestions(Closure $change): void
    {
        // The messages belong to positions, which change here.
        $this->resetErrorBag();
        $this->quiz['questions'] = array_values($change($this->quiz['questions'] ?? []));
    }

    private function section(int $sectionId): CourseSection
    {
        $this->resetErrorBag();

        return $this->course()->sections()->findOrFail($sectionId);
    }

    private function lesson(int $lessonId): Lesson
    {
        $this->resetErrorBag();

        return $this->course()->lessons()->findOrFail($lessonId);
    }

    /** Every action starts here, with the check that belongs to the scope. */
    private function course(): Course
    {
        if ($this->companyId !== null) {
            // The practice was switched in another tab: this page is out of date.
            abort_unless(app(CompanyContext::class)->current()?->id === $this->companyId, 419);
        }

        abort_unless(app(CourseAccess::class)->canManage(auth()->user(), $this->companyId), 404);

        return Course::query()->where('owner_company_id', $this->companyId)->findOrFail($this->courseId);
    }

    public function render(): View
    {
        return $this->view([
            'sections' => $this->course()->sections()->with('lessons.file')->get(),
            'chosenType' => LessonType::tryFrom($this->type) ?? LessonType::Text,
        ]);
    }
};
?>

<div>
    <x-ui.card data-tour="content" title="Content">
        <x-slot:actions><x-ui.button variant="secondary" :href="$companyId === null ? route('platform.course.preview', $courseId) : route('company.course.preview', $courseId)" wire:navigate>Preview</x-ui.button></x-slot:actions>

        @error('content')
            <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
        @enderror

        @foreach ($sections as $item)
            <section class="flex flex-col gap-3 rounded-xl border border-empower-border p-4" wire:key="section-{{ $item->id }}">
                @if ($renaming === $item->id)
                    <form wire:submit="saveSection" class="flex max-w-lg flex-col gap-3">
                        <x-ui.field name="sectionTitle" label="Section title" required><x-ui.input name="sectionTitle" wire:model="sectionTitle" maxlength="255" /></x-ui.field>
                        <div class="flex gap-2"><x-ui.button type="submit">Save title</x-ui.button><x-ui.button variant="ghost" wire:click="stopRenaming">Cancel</x-ui.button></div>
                    </form>
                @else
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold text-navy">{{ $item->title }}</h3>
                        <div class="flex flex-wrap">
                            @unless ($loop->first)<x-ui.button variant="ghost" wire:click="moveSection({{ $item->id }}, -1)">Up<span class="sr-only">: section {{ $item->title }}</span></x-ui.button>@endunless
                            @unless ($loop->last)<x-ui.button variant="ghost" wire:click="moveSection({{ $item->id }}, 1)">Down<span class="sr-only">: section {{ $item->title }}</span></x-ui.button>@endunless
                            <x-ui.button variant="ghost" wire:click="rename({{ $item->id }})">Rename<span class="sr-only"> section {{ $item->title }}</span></x-ui.button>
                            @if ($item->lessons->isEmpty())<x-ui.button variant="ghost" wire:click="removeSection({{ $item->id }})">Remove<span class="sr-only"> section {{ $item->title }}</span></x-ui.button>@endif
                        </div>
                    </div>
                @endif

                @if ($item->lessons->isNotEmpty())
                    <ol class="flex flex-col divide-y divide-empower-border text-sm">
                        @foreach ($item->lessons as $entry)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-1" wire:key="lesson-{{ $entry->id }}">
                                <span>{{ $entry->title }} <span class="block text-xs text-empower-subtle">{{ $entry->type->label() }}{{ $entry->file === null ? '' : ', '.$entry->file->original_name }}{{ $entry->is_required ? '' : ', optional' }}</span></span>
                                <span class="flex flex-wrap">
                                    @unless ($loop->first)<x-ui.button variant="ghost" wire:click="moveLesson({{ $entry->id }}, -1)">Up<span class="sr-only">: {{ $entry->title }}</span></x-ui.button>@endunless
                                    @unless ($loop->last)<x-ui.button variant="ghost" wire:click="moveLesson({{ $entry->id }}, 1)">Down<span class="sr-only">: {{ $entry->title }}</span></x-ui.button>@endunless
                                    <x-ui.button variant="ghost" wire:click="editLesson({{ $entry->id }})">Edit<span class="sr-only"> {{ $entry->title }}</span></x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="removeLesson({{ $entry->id }})" wire:confirm="Remove the lesson {{ $entry->title }}?">Remove<span class="sr-only"> {{ $entry->title }}</span></x-ui.button>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                @endif

                <div><x-ui.button variant="secondary" wire:click="newLesson({{ $item->id }})">Add a lesson</x-ui.button></div>
            </section>
        @endforeach

        @if ($isEditing)
            <form wire:submit="saveLesson" wire:key="form-{{ $lessonId ?? 'new' }}-{{ $type }}" class="flex flex-col gap-4 rounded-xl border-2 border-accent-dark p-4">
                <h3 class="font-semibold text-navy">{{ $lessonId === null ? 'New lesson' : 'Edit lesson' }}</h3>
                <div class="grid items-start gap-4 md:grid-cols-2">
                    <x-ui.field name="lessonTitle" label="Title" required><x-ui.input name="lessonTitle" wire:model="lessonTitle" maxlength="255" /></x-ui.field>
                    <x-ui.field name="section" label="Section" required>
                        <x-ui.select name="section" wire:model="section">
                            @foreach ($sections as $item)<option value="{{ $item->id }}">{{ $item->title }}</option>@endforeach
                        </x-ui.select>
                    </x-ui.field>
                </div>

                @if ($lessonId === null)
                    <x-ui.field name="type" label="Kind of lesson" class="max-w-sm" required>
                        <x-ui.select name="type" wire:model.live="type">
                            @foreach (LessonType::cases() as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                        </x-ui.select>
                    </x-ui.field>
                @endif

                @if ($chosenType === LessonType::Text)
                    <div class="flex flex-col gap-1.5">
                        <span class="text-sm font-medium">Text <span class="text-danger" aria-hidden="true">*</span></span>
                        <x-rich-text model="body" label="Text of the lesson" />
                        @error('body')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                @elseif ($chosenType === LessonType::VideoLink)
                    <x-ui.field name="videoUrl" label="Address of the video" hint="From YouTube or Vimeo. Anyone with the address can also watch it there." required><x-ui.input name="videoUrl" type="url" wire:model="videoUrl" /></x-ui.field>
                @elseif ($chosenType === LessonType::Quiz)
                    <x-quiz-form :$quiz />
                @else
                    <div x-data="{ progress: null }" x-on:livewire-upload-start="progress = 0" x-on:livewire-upload-progress="progress = $event.detail.progress" x-on:livewire-upload-finish="progress = null" x-on:livewire-upload-error="progress = null" class="flex flex-col gap-2">
                        <x-ui.field name="file" :label="$lessonId === null ? 'File' : 'New file (leave empty to keep the present one)'" :hint="$chosenType->label().', up to '.$chosenType->maxMegabytes().' MB'" :required="$lessonId === null"><x-ui.input name="file" type="file" wire:model="file" :accept="$chosenType->accept()" /></x-ui.field>
                        <progress x-cloak x-show="progress !== null" max="100" x-bind:value="progress" class="w-full" aria-label="Upload"></progress>
                    </div>
                @endif

                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="required" class="size-4 accent-navy"> Needed to finish the course</label>

                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="file, saveLesson">Save lesson</x-ui.button>
                    <x-ui.button variant="ghost" wire:click="closeLesson">Cancel</x-ui.button>
                </div>
            </form>
        @endif

        <form wire:submit="addSection" class="flex max-w-lg flex-col gap-3">
            <x-ui.field name="newSection" label="New section" hint="A section groups lessons, for example by topic." required><x-ui.input name="newSection" wire:model="newSection" maxlength="255" /></x-ui.field>
            <div><x-ui.button type="submit" variant="secondary">Add section</x-ui.button></div>
        </form>
    </x-ui.card>
</div>
