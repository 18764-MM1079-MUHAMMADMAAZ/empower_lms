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
use App\Modules\Roles\Enums\PlatformPermission;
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

    /** Where the form for a new lesson is open. The lesson can still go to another section. */
    #[Locked]
    public ?int $openSection = null;

    public string $section = '';

    public string $type = 'text';

    public string $lessonTitle = '';

    public bool $required = true;

    public string $body = '';

    public string $videoUrl = '';

    public $file = null;

    /** @var array<string, mixed> see QuizWriter::form() */
    public array $quiz = [];

    public string $notice = '';

    /** The form can only be drawn when the questions have their usual shape. A browser can send anything. */
    public function updatedQuiz(): void
    {
        $questions = $this->quiz['questions'] ?? [];
        abort_unless(is_array($questions) && array_all($questions, fn (mixed $question): bool => is_array($question)
            && is_scalar($question['type'] ?? null) && is_scalar($question['one'] ?? null)
            && is_array($question['options'] ?? null) && array_all($question['options'], fn (mixed $option): bool => is_scalar($option))
            && is_array($question['many'] ?? null) && array_all($question['many'], fn (mixed $right): bool => is_scalar($right))), 400);
    }

    public function addSection(ManageContent $content): void
    {
        $course = $this->course();
        $this->notice = '';
        $this->validate(['newSection' => ['required', 'string', 'max:255']], attributes: ['newSection' => 'title']);
        $content->addSection($course, $this->newSection, auth()->user());
        $this->notice = 'The section “'.trim($this->newSection).'” is added.';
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
        $this->notice = 'The section title is saved.';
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
        $this->notice = 'The section is removed.';
    }

    public function newLesson(int $sectionId): void
    {
        $section = $this->section($sectionId);
        $this->closeLesson();
        $this->openSection = $section->id;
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
        $this->reset('isEditing', 'lessonId', 'openSection', 'section', 'type', 'lessonTitle', 'required', 'body', 'videoUrl', 'file', 'quiz');
        $this->resetErrorBag();
    }

    public function saveLesson(ManageContent $content): void
    {
        $this->course();
        $this->notice = '';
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
        $this->notice = 'The lesson “'.trim($this->lessonTitle).'” is saved.';
        $this->closeLesson();
        $this->dispatch('course-changed');
    }

    public function moveLesson(int $lessonId, int $step, ManageContent $content): void
    {
        $content->moveLesson($this->lesson($lessonId), $step, auth()->user());
    }

    public function removeLesson(int $lessonId, ManageContent $content): void
    {
        $content->removeLesson($this->lesson($lessonId), auth()->user());
        $this->notice = 'The lesson is removed.';
        $this->closeLesson();
        $this->dispatch('course-changed');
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
        $this->notice = '';

        return $this->course()->sections()->findOrFail($sectionId);
    }

    private function lesson(int $lessonId): Lesson
    {
        $this->resetErrorBag();
        $this->notice = '';

        return $this->course()->lessons()->findOrFail($lessonId);
    }

    /** Every action starts here, with the check that belongs to the scope. */
    private function course(): Course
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
        return $this->view([
            'sections' => $this->course()->sections()->with(['lessons.file', 'lessons.package'])->get(),
            'chosenType' => LessonType::tryFrom($this->type) ?? LessonType::Text,
        ]);
    }
};
?>

<div id="content-lessons" class="scroll-mt-22">
    <x-ui.card data-tour="content" title="Content">
        @php($count = $sections->sum(fn (CourseSection $item): int => $item->lessons->count()))
        @if ($count > 0)
            <x-slot:actions><span class="text-sm text-empower-subtle">{{ $count }} {{ Str::plural('lesson', $count) }} in {{ $sections->count() }} {{ Str::plural('section', $sections->count()) }}</span></x-slot:actions>
        @endif

        @if ($notice !== '')
            {{-- Follows the page, because the place of the change can be far down. --}}
            <x-ui.alert tone="success" class="sticky top-20 z-10 bg-success-soft" wire:key="notice">{{ $notice }}</x-ui.alert>
        @endif

        @error('content')
            <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
        @enderror

        @if ($sections->isEmpty())
            <p class="max-w-prose text-sm text-empower-subtle">A course is made of sections, and each section holds lessons: texts, videos, documents and quizzes. Begin with the first section. A short course needs only one.</p>
        @endif

        @foreach ($sections as $item)
            <section class="border-t-2 border-b border-t-navy border-b-empower-border" wire:key="section-{{ $item->id }}" aria-label="Section {{ $item->title }}">
                @if ($renaming === $item->id)
                    <form wire:submit="saveSection" class="border-b border-empower-border bg-page px-3 py-3">
                        <x-ui.field name="sectionTitle" label="Section title" required class="max-w-xl">
                            <div class="flex flex-wrap gap-2">
                                <x-ui.input name="sectionTitle" wire:model="sectionTitle" maxlength="255" x-init="$el.focus()" class="min-w-0 flex-1 basis-48" />
                                <x-ui.button type="submit">Save title</x-ui.button><x-ui.button variant="secondary" wire:click="stopRenaming">Cancel</x-ui.button>
                            </div>
                        </x-ui.field>
                    </form>
                @else
                    <div class="flex items-center justify-between gap-3 border-b border-empower-border bg-page py-1.5 pr-1.5 pl-3">
                        <h3 class="min-w-0 text-sm font-semibold break-words text-navy"><span class="font-normal text-empower-subtle">{{ $loop->iteration }}.</span> {{ $item->title }}</h3>
                        <div class="flex shrink-0">
                            @if ($sections->count() > 1)
                                <x-ui.icon-button icon="up" label="Move section {{ $item->title }} up" wire:click="moveSection({{ $item->id }}, -1)" :disabled="$loop->first" />
                                <x-ui.icon-button icon="down" label="Move section {{ $item->title }} down" wire:click="moveSection({{ $item->id }}, 1)" :disabled="$loop->last" />
                            @endif
                            <x-ui.icon-button icon="edit" label="Rename section {{ $item->title }}" wire:click="rename({{ $item->id }})" />
                            @if ($item->lessons->isEmpty())<x-ui.icon-button icon="remove" label="Remove section {{ $item->title }}" wire:click="removeSection({{ $item->id }})" />@endif
                        </div>
                    </div>
                @endif

                @if ($item->lessons->isNotEmpty())
                    <ol class="flex flex-col divide-y divide-empower-border text-sm">
                        @foreach ($item->lessons as $entry)
                            <li wire:key="lesson-{{ $entry->id }}">
                                @if ($isEditing && $lessonId === $entry->id)
                                    <div class="p-3 sm:p-4" wire:key="editing-{{ $entry->id }}" x-init="$el.scrollIntoView({ block: 'nearest' })">
                                        <h4 class="mb-4 font-semibold text-navy">Edit lesson</h4>
                                        <x-lesson-form :$sections :$lessonId :$type :$chosenType :$quiz />
                                    </div>
                                @else
                                    <div class="flex items-center gap-3 py-2 pr-1.5 pl-3 hover:bg-page">
                                        <x-lesson-icon :type="$entry->type" class="text-empower-subtle" />
                                        <span class="min-w-0 grow break-words"><span class="font-medium">{{ $entry->title }}</span> <span class="block text-xs text-empower-subtle">{{ $entry->type->label() }}{{ ($upload = $entry->file ?? $entry->package) === null ? '' : ', '.$upload->original_name }}{{ $entry->is_required ? '' : ', optional' }}</span></span>
                                        <span class="flex shrink-0">
                                            @if ($item->lessons->count() > 1)
                                                <x-ui.icon-button icon="up" label="Move {{ $entry->title }} up" wire:click="moveLesson({{ $entry->id }}, -1)" :disabled="$loop->first" />
                                                <x-ui.icon-button icon="down" label="Move {{ $entry->title }} down" wire:click="moveLesson({{ $entry->id }}, 1)" :disabled="$loop->last" />
                                            @endif
                                            <x-ui.icon-button icon="edit" label="Edit {{ $entry->title }}" wire:click="editLesson({{ $entry->id }})" />
                                            <x-ui.icon-button icon="remove" label="Remove {{ $entry->title }}" wire:click="removeLesson({{ $entry->id }})" data-confirm="Remove" wire:confirm.danger="Remove the lesson {{ $entry->title }}?" />
                                        </span>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($isEditing && $lessonId === null && $openSection === $item->id)
                    <div @class(['p-3 sm:p-4', 'border-t border-empower-border' => $item->lessons->isNotEmpty()]) wire:key="new-in-{{ $item->id }}" x-init="$el.scrollIntoView({ block: 'nearest' })">
                        <h4 class="mb-4 text-sm font-semibold text-navy">New lesson</h4>
                        <x-lesson-form :$sections :$lessonId :$type :$chosenType :$quiz />
                    </div>
                @else
                    <div @class(['flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2.5', 'border-t border-empower-border' => $item->lessons->isNotEmpty()])>
                        <x-ui.button variant="secondary" is-small wire:click="newLesson({{ $item->id }})">Add a lesson<span class="sr-only"> to {{ $item->title }}</span></x-ui.button>
                        @if ($item->lessons->isEmpty())<span class="text-sm text-empower-subtle">This section has no lessons yet.</span>@endif
                    </div>
                @endif
            </section>
        @endforeach

        <form wire:submit="addSection" class="max-w-xl">
            <x-ui.field name="newSection" :label="$sections->isEmpty() ? 'Name of the first section' : 'Another section'" required>
                <div class="flex flex-wrap gap-2">
                    <x-ui.input name="newSection" wire:model="newSection" maxlength="255" placeholder="For example: Introduction" class="min-w-0 flex-1 basis-48" />
                    <x-ui.button type="submit" variant="secondary">Add section</x-ui.button>
                </div>
            </x-ui.field>
        </form>
    </x-ui.card>
</div>
