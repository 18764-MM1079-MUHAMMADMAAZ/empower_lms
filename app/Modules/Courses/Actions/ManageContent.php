<?php

namespace App\Modules\Courses\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Data\LessonDraft;
use App\Modules\Courses\Data\VideoLink;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Courses\Services\LessonFileInspector;
use App\Modules\Courses\Services\LessonText;
use App\Modules\Learning\Jobs\FinishDoneCourses;
use App\Modules\Quizzes\Services\QuizWriter;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Scorm\Models\ScormPackage;
use App\Modules\Scorm\Services\PackageFiles;
use App\Modules\TrainingSessions\Models\TrainingSession;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Builds a course from sections and lessons. Each change locks the course, so the order stays whole. */
class ManageContent
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly LessonText $text,
        private readonly LessonFileInspector $inspector,
        private readonly QuizWriter $quizzes,
        private readonly PackageFiles $packages,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws AuthorizationException */
    public function addSection(Course $course, string $title, User $by): CourseSection
    {
        return $this->change($course->id, $by, function (Course $course) use ($title, $by): CourseSection {
            $section = (new CourseSection)->forceFill(['course_id' => $course->id, 'title' => trim($title), 'position' => (int) $course->sections()->max('position') + 1]);
            $section->save();
            $this->audit->record(AuditAction::CourseContentChanged, $section, $course->owner_company_id, $by, after: ['change' => 'section added', 'title' => $section->title]);

            return $section;
        });
    }

    /** @throws AuthorizationException */
    public function renameSection(CourseSection $section, string $title, User $by): void
    {
        $this->change($section->course_id, $by, function (Course $course) use ($section, $title, $by): void {
            $section = $course->sections()->findOrFail($section->id);
            $before = $section->title;
            $section->forceFill(['title' => trim($title)])->save();
            $this->audit->record(AuditAction::CourseContentChanged, $section, $course->owner_company_id, $by, ['title' => $before], ['change' => 'section renamed', 'title' => $section->title]);
        });
    }

    /**
     * @param  int  $step  -1 for up, 1 for down
     *
     * @throws AuthorizationException
     */
    public function moveSection(CourseSection $section, int $step, User $by): void
    {
        $this->change($section->course_id, $by, fn (Course $course) => $this->move($course->sections()->get()->all(), $section->id, $step));
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function removeSection(CourseSection $section, User $by): void
    {
        $this->change($section->course_id, $by, function (Course $course) use ($section, $by): void {
            $section = $course->sections()->findOrFail($section->id);

            if ($section->lessons()->exists()) {
                throw ValidationException::withMessages(['content' => 'This section still has lessons. Move or remove them first.']);
            }

            $section->delete();
            $this->audit->record(AuditAction::CourseContentChanged, $section, $course->owner_company_id, $by, ['title' => $section->title], ['change' => 'section removed']);
        });
    }

    /**
     * Adds a lesson at the end of the section, or changes an existing one. The type cannot change
     * later: people may already have finished the lesson.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function saveLesson(CourseSection $section, ?Lesson $lesson, LessonDraft $draft, User $by): Lesson
    {
        // Before looking at the upload: only an editor may have files examined and stored.
        $this->access->authorize($by, $section->course()->firstOrFail()->owner_company_id, PlatformPermission::Courses);
        $type = $lesson?->type ?? $draft->type;
        $content = $this->content($type, $draft);
        $quiz = $type === LessonType::Quiz ? $this->quizzes->check($draft->quiz ?? []) : null;
        $stored = $type->hasFile() && $draft->file !== null ? $this->store($draft->file, $type, $by) : null;

        $package = $type === LessonType::Scorm && $draft->file !== null ? $this->packages->store($draft->file, $by) : null;

        if (($type->hasFile() || $type === LessonType::Scorm) && $stored === null && $package === null && $lesson === null) {
            throw ValidationException::withMessages(['file' => 'Choose a file.']);
        }

        try {
            return $this->change($section->course_id, $by, function (Course $course) use ($section, $lesson, $draft, $type, $content, $quiz, $stored, $package, $by): Lesson {
                $section = $course->sections()->findOrFail($section->id);
                $isNew = $lesson === null;
                $lesson = $isNew ? (new Lesson)->forceFill(['course_id' => $course->id, 'type' => $type]) : $course->lessons()->findOrFail($lesson->id);

                if ($lesson->course_section_id !== $section->id) {
                    $lesson->forceFill(['course_section_id' => $section->id, 'position' => (int) $section->lessons()->max('position') + 1]);
                }

                $lesson->forceFill(['title' => trim($draft->title), 'is_required' => $draft->isRequired, ...$content])->save();

                if ($stored !== null) {
                    $this->replaceFile($lesson, $stored);
                }

                if ($package !== null) {
                    $this->replacePackage($lesson, $package);
                }

                if ($quiz !== null) {
                    $this->quizzes->save($lesson, $quiz);
                }

                $this->audit->record(AuditAction::CourseContentChanged, $lesson, $course->owner_company_id, $by, after: [
                    'change' => $isNew ? 'lesson added' : 'lesson changed', 'title' => $lesson->title, 'new_file' => $stored['checksum'] ?? $package['checksum'] ?? null,
                ]);

                if (! $isNew) {
                    FinishDoneCourses::dispatch($course->id);
                }

                return $lesson;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                rescue(fn () => Storage::disk('lessons')->delete($stored['path']));
            }

            if ($package !== null) {
                $this->packages->delete($package['folder']);
            }

            throw $e;
        }
    }

    /**
     * @param  int  $step  -1 for up, 1 for down
     *
     * @throws AuthorizationException
     */
    public function moveLesson(Lesson $lesson, int $step, User $by): void
    {
        $this->change($lesson->course_id, $by, function (Course $course) use ($lesson, $step): void {
            $lesson = $course->lessons()->findOrFail($lesson->id);
            $this->move(Lesson::query()->where('course_section_id', $lesson->course_section_id)->orderBy('position')->orderBy('id')->get()->all(), $lesson->id, $step);
        });
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function removeLesson(Lesson $lesson, User $by): void
    {
        $this->change($lesson->course_id, $by, function (Course $course) use ($lesson, $by): void {
            $lesson = $course->lessons()->findOrFail($lesson->id);

            if ($course->status === CourseStatus::Published && $course->lessons()->count() === 1) {
                throw ValidationException::withMessages(['content' => 'A published course needs at least one lesson. Archive the course instead.']);
            }

            if (TrainingSession::query()->upcoming()->where('lesson_id', $lesson->id)->exists()) {
                throw ValidationException::withMessages(['content' => 'Sessions are planned for this lesson. Cancel them first.']);
            }

            $lesson->delete();
            $this->audit->record(AuditAction::CourseContentChanged, $lesson, $course->owner_company_id, $by, ['title' => $lesson->title], ['change' => 'lesson removed']);
            // It may have been the last one that someone was missing.
            FinishDoneCourses::dispatch($course->id);
        });
    }

    /**
     * @template T
     *
     * @param  Closure(Course): T  $change
     * @return T
     */
    private function change(int $courseId, User $by, Closure $change): mixed
    {
        return DB::transaction(function () use ($courseId, $by, $change): mixed {
            $course = Course::query()->lockForUpdate()->findOrFail($courseId);
            $this->access->authorize($by, $course->owner_company_id, PlatformPermission::Courses);

            return $change($course);
        });
    }

    /**
     * @param  list<CourseSection>|list<Lesson>  $items  in their present order
     */
    private function move(array $items, int $id, int $step): void
    {
        $from = array_search($id, array_column($items, 'id'), true);
        $to = $from === false ? null : $from + ($step < 0 ? -1 : 1);

        if ($to !== null && isset($items[$to])) {
            [$items[$from], $items[$to]] = [$items[$to], $items[$from]];
        }

        foreach ($items as $index => $item) {
            $item->forceFill(['position' => $index + 1])->save();
        }
    }

    /**
     * @return array<string, string|null>
     *
     * @throws ValidationException
     */
    private function content(LessonType $type, LessonDraft $draft): array
    {
        if ($type === LessonType::VideoLink) {
            $link = VideoLink::fromUrl((string) $draft->videoUrl) ?? throw ValidationException::withMessages(['videoUrl' => 'Paste the address of a video on YouTube or Vimeo.']);

            return ['embed_host' => $link->host, 'embed_id' => $link->id, 'embed_key' => $link->key];
        }

        if (! in_array($type, [LessonType::Text, LessonType::Session], true)) {
            return [];
        }

        if (strlen((string) $draft->body) > LessonText::MAX_BYTES) {
            throw ValidationException::withMessages(['body' => 'This text is too long for one lesson. Split it into several.']);
        }

        $body = $this->text->clean((string) $draft->body);

        if ($type === LessonType::Session) {
            return ['body' => $this->text->isEmpty($body) ? null : $body];
        }

        return $this->text->isEmpty($body) ? throw ValidationException::withMessages(['body' => 'Write the text of this lesson.']) : ['body' => $body];
    }

    /**
     * @return array<string, string|int>
     *
     * @throws ValidationException
     */
    private function store(UploadedFile $file, LessonType $type, User $by): array
    {
        $kind = $this->inspector->inspect($file, $type);
        $checksum = hash_file('sha256', $file->getRealPath());
        $size = $file->getSize();
        $path = Storage::disk('lessons')->putFileAs(now()->format('Y/m'), $file, Str::random(40).'.'.$kind['extension']);

        return [
            'path' => $path,
            // The ending follows the content, whatever the file was called.
            'original_name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'file', 200, '').'.'.$kind['extension'],
            'mime' => $kind['mime'],
            'size' => $size,
            'checksum' => $checksum,
            'uploaded_by' => $by->id,
        ];
    }

    /** @param  array<string, mixed>  $stored */
    private function replacePackage(Lesson $lesson, array $stored): void
    {
        $package = $lesson->package()->first() ?? new ScormPackage;
        $old = $package->exists ? $package->folder : null;
        $package->forceFill(['lesson_id' => $lesson->id, ...$stored])->save();

        if ($old !== null) {
            DB::afterCommit(fn () => $this->packages->delete($old));
        }
    }

    /** @param  array<string, string|int>  $stored */
    private function replaceFile(Lesson $lesson, array $stored): void
    {
        $file = $lesson->file()->first() ?? new LessonFile;
        $old = $file->exists ? $file->path : null;
        $file->forceFill(['lesson_id' => $lesson->id, ...$stored])->save();

        if ($old !== null) {
            // The change is saved by then, so a file that cannot be deleted is only reported.
            DB::afterCommit(fn () => rescue(fn () => Storage::disk('lessons')->delete($old)));
        }
    }
}
