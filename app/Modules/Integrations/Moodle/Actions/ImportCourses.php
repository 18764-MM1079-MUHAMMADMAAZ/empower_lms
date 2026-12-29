<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Certificates\Actions\ManageCertificateDesign;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Certificates\Services\CertificatePdf;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Courses\Services\LessonFileInspector;
use App\Modules\Integrations\Moodle\Data\ImportReport;
use App\Modules\Integrations\Moodle\Enums\MoodleRecordKind;
use App\Modules\Integrations\Moodle\Services\ImportedRecords;
use App\Modules\Integrations\Moodle\Services\MoodleCertificate;
use App\Modules\Integrations\Moodle\Services\MoodleQuiz;
use App\Modules\Integrations\Moodle\Services\MoodleSource;
use App\Modules\Integrations\Moodle\Services\SlidePdf;
use App\Modules\Quizzes\Services\QuizWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Courses with their files, quizzes and certificate designs. A course that is here already is left alone. */
class ImportCourses
{
    private const array DOCUMENTS = ['docx', 'xlsx', 'pptx'];

    /** @var list<string> stored on the "lessons" disk in this run, to remove when it fails */
    private array $stored = [];

    public function __construct(
        private readonly MoodleSource $moodle,
        private readonly ImportedRecords $records,
        private readonly MoodleQuiz $quizzes,
        private readonly MoodleCertificate $certificates,
        private readonly SlidePdf $slides,
        private readonly LessonFileInspector $inspector,
        private readonly QuizWriter $writer,
        private readonly ManageCertificateDesign $designs,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  bool  $storesFiles  false only counts */
    public function handle(ImportReport $report, bool $storesFiles): void
    {
        $this->stored = [];
        $categories = $this->moodle->table('course_categories')->pluck('name', 'id');

        // Course 1 is Moodle's front page.
        foreach ($this->moodle->table('course')->where('id', '>', 1)->orderBy('id')->get(['id', 'fullname', 'summary', 'visible', 'category']) as $row) {
            if ($this->records->find(MoodleRecordKind::Course, $row->id) === null) {
                $this->course($row, MoodleSource::text($categories[$row->category] ?? ''), $report, $storesFiles);
            }
        }
    }

    /** For a course that Moodle has deleted, but that people have finished. */
    public function archived(int $moodleId, string $title, ImportReport $report): int
    {
        $course = (new Course)->forceFill(['title' => Str::limit($title, 255, ''), 'status' => CourseStatus::Archived, 'gives_certificate' => false]);
        $course->save();
        $this->records->remember(MoodleRecordKind::Course, $moodleId, $course->id);
        $report->count('Deleted courses, archived here for their history');

        return $course->id;
    }

    public function removeFiles(): void
    {
        foreach ($this->stored as $path) {
            rescue(fn () => Storage::disk(CertificatePdf::DISK)->delete($path));
        }

        $this->stored = [];
    }

    private function course(object $row, string $category, ImportReport $report, bool $storesFiles): void
    {
        $modules = $this->modules($row->id);
        $lessons = $modules->map(fn (object $module): ?array => $this->lesson($module, $row->fullname, $report))->filter()->values();
        $hasQuiz = $lessons->contains(fn (array $lesson): bool => $lesson['type'] === LessonType::Quiz);
        $certificate = $modules->firstWhere('type', 'customcert');

        $course = (new Course)->forceFill([
            'title' => Str::limit(MoodleSource::text($row->fullname), 255, ''),
            'description' => MoodleSource::text($row->summary) ?: null,
            'category_id' => $category === '' ? null : CourseCategory::query()->firstOrCreate(['name' => Str::limit($category, 100, '')])->id,
            // Without lessons it cannot be published.
            'status' => $row->visible && $lessons->isNotEmpty() ? CourseStatus::Published : CourseStatus::Draft,
            'gives_certificate' => $certificate !== null,
            'certificate_design_id' => $certificate === null ? null : $this->design($certificate, $report, $storesFiles),
        ]);
        $course->save();
        $this->records->remember(MoodleRecordKind::Course, $row->id, $course->id);
        $report->count('Courses');

        $section = null;

        foreach ($lessons as $position => $draft) {
            if ($section === null || $section->title !== $draft['section']) {
                $section = (new CourseSection)->forceFill(['course_id' => $course->id, 'title' => $draft['section'], 'position' => ($section->position ?? 0) + 1]);
                $section->save();
            }

            $lesson = (new Lesson)->forceFill([
                'course_id' => $course->id, 'course_section_id' => $section->id, 'title' => $draft['title'], 'type' => $draft['type'], 'position' => $position + 1,
                // With a quiz, the video and the quiz count. Slides and overviews repeat what the video says.
                'is_required' => ! $hasQuiz || in_array($draft['type'], [LessonType::Video, LessonType::Quiz], true),
            ]);
            $lesson->save();
            $this->records->remember(MoodleRecordKind::Lesson, $draft['module'], $lesson->id);
            $report->count('Lessons');

            if ($draft['type'] === LessonType::Quiz) {
                $this->writer->save($lesson, $draft['quiz']);
                $report->count('Quiz questions', count($draft['quiz']['questions']));
            } else {
                $this->file($lesson, $draft['file'](), $storesFiles);
            }
        }

        $this->audit->record(AuditAction::CourseCreated, $course, after: ['title' => $course->title, 'moodle_id' => $row->id]);
    }

    /** @return Collection<int, object{id: int, type: string, instance: int, section: string}> in the order of the course page */
    private function modules(int $courseId): Collection
    {
        $modules = $this->moodle->table('course_modules as cm')->join('modules as m', 'm.id', '=', 'cm.module')
            ->where('cm.course', $courseId)->where('cm.visible', 1)->where('cm.deletioninprogress', 0)->get(['cm.id', 'cm.instance', 'cm.section', 'm.name as type'])->groupBy('section');

        return $this->moodle->table('course_sections')->where('course', $courseId)->where('visible', 1)->orderBy('section')->get(['id', 'section', 'name', 'sequence'])
            ->flatMap(function (object $section) use ($modules): Collection {
                $order = array_flip(explode(',', (string) $section->sequence));
                $title = MoodleSource::text($section->name) ?: ((int) $section->section === 0 ? 'Training' : "Section {$section->section}");

                return ($modules[$section->id] ?? collect())->sortBy(fn (object $module): int => $order[$module->id] ?? PHP_INT_MAX)
                    ->map(fn (object $module): object => (object) [...(array) $module, 'section' => Str::limit($title, 255, '')])->values();
            });
    }

    /** @return array{module: int, section: string, title: string, type: LessonType, file?: callable(): UploadedFile, quiz?: array<string, mixed>}|null */
    private function lesson(object $module, string $course, ImportReport $report): ?array
    {
        if ($module->type === 'customcert') {
            return null;
        }

        $record = in_array($module->type, ['resource', 'scorm', 'quiz'], true) ? $this->moodle->table($module->type)->find($module->instance) : null;

        if ($record === null) {
            $report->note("{$course}: an activity of the kind \"{$module->type}\" was left out.");

            return null;
        }

        $lesson = ['module' => $module->id, 'section' => $module->section, 'title' => Str::limit(MoodleSource::text($record->name), 255, '')];

        if ($module->type === 'quiz') {
            try {
                return [...$lesson, 'type' => LessonType::Quiz, 'quiz' => $this->writer->check($this->quizzes->form($record))];
            } catch (ValidationException $e) {
                throw new RuntimeException("The quiz \"{$lesson['title']}\" of {$course} cannot be taken over: {$e->getMessage()}", previous: $e);
            }
        }

        $files = $this->moodle->moduleFiles($module->id, 'mod_'.$module->type);
        $slides = $module->type === 'scorm' ? $this->slides->slides($files) : collect();

        if ($slides->isNotEmpty()) {
            return [...$lesson, 'type' => LessonType::Pdf, 'file' => fn (): UploadedFile => $this->slides->make($this->moodle, $slides, $lesson['title'])];
        }

        // Of a package, the PDF inside it.
        $file = $module->type === 'scorm' ? $files->first(fn (object $file): bool => $this->type($file) === LessonType::Pdf) : $files->first();
        $type = $file === null ? null : $this->type($file);

        if ($type === null) {
            $report->note("{$course}: \"{$lesson['title']}\" has no file that the LMS can show. It was left out.");

            return null;
        }

        return [...$lesson, 'type' => $type, 'file' => fn (): UploadedFile => $this->moodle->upload($file)];
    }

    private function type(object $file): ?LessonType
    {
        $extension = strtolower(pathinfo($file->filename, PATHINFO_EXTENSION));

        return match (true) {
            $extension === 'mp4' => LessonType::Video,
            $extension === 'pdf' => LessonType::Pdf,
            in_array($extension, self::DOCUMENTS, true) => LessonType::Document,
            default => null,
        };
    }

    private function file(Lesson $lesson, UploadedFile $file, bool $storesFiles): void
    {
        $kind = $this->inspector->inspect($file, $lesson->type);
        $path = now()->format('Y/m').'/'.Str::random(40).'.'.$kind['extension'];

        if ($storesFiles) {
            $this->stored[] = $path;

            if (Storage::disk(CertificatePdf::DISK)->putFileAs(dirname($path), $file, basename($path)) === false) {
                throw new RuntimeException("The file of \"{$lesson->title}\" could not be stored.");
            }
        }

        (new LessonFile)->forceFill([
            'lesson_id' => $lesson->id, 'path' => $path, 'original_name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'file', 200, '').'.'.$kind['extension'],
            'mime' => $kind['mime'], 'size' => $file->getSize(), 'checksum' => hash_file('sha256', $file->getRealPath()), 'uploaded_by' => null,
        ])->save();
    }

    private function design(object $module, ImportReport $report, bool $storesFiles): ?int
    {
        $templateId = (int) $this->moodle->table('customcert')->where('id', $module->instance)->value('templateid');
        $known = $this->records->find(MoodleRecordKind::CertificateDesign, $templateId);

        if ($known !== null) {
            return $known;
        }

        $design = $this->certificates->design($templateId, $report);

        if ($design === null) {
            return null;
        }

        $name = CertificateDesign::query()->where('name', $design['name'])->exists() ? mb_substr($design['name'], 0, 70)." (Moodle {$templateId})" : $design['name'];
        $saved = $this->designs->create($name, null, $design['layout'], $storesFiles ? $design['background'] : null);
        $path = $saved->currentVersion()->value('background_path');

        if ($path !== null) {
            $this->stored[] = $path;
        }

        $this->records->remember(MoodleRecordKind::CertificateDesign, $templateId, $saved->id);
        $report->count('Certificate designs');

        return $saved->id;
    }
}
