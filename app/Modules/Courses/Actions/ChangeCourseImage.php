<?php

namespace App\Modules\Courses\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Support\PictureInspector;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** The picture of a course. The browser cuts it (resources/js/picture-editor.js); here it is checked and kept. */
class ChangeCourseImage
{
    public const int WIDTH = 1280;

    public const int HEIGHT = 720;

    /** Of the picture before it is cut, on its longer and its shorter side. */
    public const array MIN_ORIGINAL = [640, 360];

    public function __construct(private readonly CourseAccess $access, private readonly AuditLogger $audit, private readonly PictureInspector $inspector) {}

    /**
     * @param  UploadedFile|null  $original  null when the picture that is there was only cut again
     * @param  string  $basis  the version of the original that was on the screen, see Course::imageVersion()
     * @param  array<array-key, mixed>  $edits  as the browser sent them
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function save(Course $course, UploadedFile $picture, ?UploadedFile $original, string $basis, array $edits, User $by): void
    {
        $this->access->authorize($by, $course->owner_company_id, PlatformPermission::Courses);
        $edits = $this->check($edits);
        $files = ['image_path' => $this->inspectPicture($picture), ...($original === null ? [] : ['image_original_path' => $this->inspectOriginal($original)])];
        $stored = [];

        try {
            foreach ($files as $column => [$file, $extension]) {
                $path = Storage::disk(Course::IMAGE_DISK)->putFileAs('course-images', $file, Str::random(40).'.'.$extension);

                if ($path === false) {
                    $this->refuse('The picture could not be stored. Try again.');
                }

                $stored[$column] = $path;
            }

            $this->replace($course, $by, function (Course $course) use ($stored, $edits, $original, $basis): array {
                if ($original === null && ($course->image_original_path === null || ! hash_equals($course->imageVersion('image_original_path'), $basis))) {
                    $this->refuse('Someone else changed this image in the meantime. Load the page again.');
                }

                return [...$stored, 'image_edits' => $edits];
            });
        } catch (Throwable $e) {
            $this->drop($stored);

            throw $e;
        }
    }

    /** @throws AuthorizationException */
    public function remove(Course $course, User $by): void
    {
        $this->replace($course, $by, fn (): array => ['image_path' => null, 'image_original_path' => null, 'image_edits' => null]);
    }

    /**
     * Changes the course, and deletes the files that it no longer needs.
     *
     * @param  callable(Course): array<string, mixed>  $values
     */
    private function replace(Course $course, User $by, callable $values): void
    {
        $unused = DB::transaction(function () use ($course, $by, $values): array {
            $course = Course::query()->lockForUpdate()->findOrFail($course->id);
            $this->access->authorize($by, $course->owner_company_id, PlatformPermission::Courses);
            $before = $course->imagePaths();
            $course->forceFill($values($course));

            if ($course->isDirty()) {
                $course->save();
                $this->audit->record(AuditAction::CourseImageChanged, $course, $course->owner_company_id, $by, ['image_path' => $before['image_path'] ?? null], ['image_path' => $course->image_path]);
            }

            return array_diff($before, $course->imagePaths());
        });

        $this->drop($unused);
    }

    /** @param  array<string, string>  $paths */
    private function drop(array $paths): void
    {
        foreach ($paths as $path) {
            rescue(fn () => Storage::disk(Course::IMAGE_DISK)->delete($path));
        }
    }

    /**
     * @return array{UploadedFile, string} with its extension
     *
     * @throws ValidationException
     */
    private function inspectPicture(UploadedFile $file): array
    {
        $kind = $this->inspector->inspect($file, 'picture');

        if ([$kind['width'], $kind['height']] !== [self::WIDTH, self::HEIGHT]) {
            $this->refuse('The picture was not cut to the right size. Load the page again.');
        }

        return [$file, $kind['extension']];
    }

    /**
     * @return array{UploadedFile, string} with its extension
     *
     * @throws ValidationException
     */
    private function inspectOriginal(UploadedFile $file): array
    {
        $kind = $this->inspector->inspect($file, 'picture');
        [$long, $short] = self::MIN_ORIGINAL;

        if (max($kind['width'], $kind['height']) < $long || min($kind['width'], $kind['height']) < $short) {
            $this->refuse("The picture is too small. It must be at least {$long} by {$short} pixels.");
        }

        return [$file, $kind['extension']];
    }

    /**
     * Only what the editor knows, so that nothing else ends up in the page of the next admin.
     *
     * @param  array<array-key, mixed>  $edits
     * @return array<string, int|float|bool>
     *
     * @throws ValidationException
     */
    private function check(array $edits): array
    {
        $checked = Validator::make($edits, [
            'turn' => ['required', 'integer', 'between:0,3'],
            'isFlipped' => ['required', 'boolean'],
            'isWhole' => ['required', 'boolean'],
            'angle' => ['required', 'numeric', 'between:-15,15'],
            'zoom' => ['required', 'numeric', 'between:1,5'],
            'x' => ['required', 'numeric', 'between:-1,1'],
            'y' => ['required', 'numeric', 'between:-1,1'],
            'brightness' => ['required', 'integer', 'between:-50,50'],
            'contrast' => ['required', 'integer', 'between:-50,50'],
            'saturation' => ['required', 'integer', 'between:-100,100'],
        ]);

        if ($checked->fails()) {
            $this->refuse('These changes cannot be saved. Load the page again.');
        }

        return collect($checked->validated())->map(fn (mixed $value, string $name): int|float|bool => match ($name) {
            'isFlipped', 'isWhole' => (bool) $value,
            'angle', 'zoom', 'x', 'y' => round((float) $value, 5),
            default => (int) $value,
        })->all();
    }

    /** @throws ValidationException */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['picture' => $message]);
    }
}
