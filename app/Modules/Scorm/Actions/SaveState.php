<?php

namespace App\Modules\Scorm\Actions;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Learning\Actions\FinishCourse;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Services\OpenCourse;
use App\Modules\Scorm\Models\ScormState;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Keeps what a package reports, and finishes the lesson once it reports that the person is done. The
 * package runs in the browser, so unlike a quiz its result cannot be checked here.
 */
class SaveState
{
    private const int MAX_SECONDS = 10_000_000;

    public function __construct(private readonly OpenCourse $course, private readonly RecordLesson $record, private readonly FinishCourse $finish) {}

    /**
     * @param  string  $checksum  of the package that is reporting
     * @param  array<string, mixed>  $input  completion, success, score in percent, location, suspend_data and seconds
     * @return bool whether this finished the lesson
     *
     * @throws ValidationException
     */
    public function handle(User $user, Company $company, int $enrollmentId, int $lessonId, string $checksum, array $input): bool
    {
        $data = Validator::make($input, [
            'completion' => ['required', 'in:completed,incomplete'],
            'success' => ['required', 'in:passed,failed,unknown'],
            'score' => ['present', 'nullable', 'numeric', 'between:0,100'],
            'location' => ['present', 'nullable', 'string', 'max:1000'],
            'suspend_data' => ['present', 'nullable', 'string', 'max:64000'],
            'seconds' => ['required', 'integer', 'between:0,'.self::MAX_SECONDS],
        ])->validate();

        return $this->course->change($user, $company, $enrollmentId, function (Enrollment $enrollment) use ($user, $lessonId, $checksum, $data): bool {
            $lesson = $this->course->lesson($enrollment, $lessonId);
            $package = $lesson->type === LessonType::Scorm ? $lesson->package()->first() : null;

            if ($package?->checksum !== $checksum) {
                throw ValidationException::withMessages(['lesson' => 'This lesson has changed in the meantime. Please reload the page.']);
            }

            $state = ScormState::query()->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson->id)->first() ?? (new ScormState)->forceFill(['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id]);
            $state->forceFill(['package_checksum' => $checksum, 'location' => $data['location'], 'suspend_data' => $data['suspend_data'], 'seconds' => $data['seconds']]);

            // Who looks back at a finished lesson does not lose the result.
            if (LessonProgress::query()->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson->id)->whereNotNull('completed_at')->exists()) {
                $state->save();

                return false;
            }

            $score = $data['score'] === null ? null : (float) $data['score'];

            // Where the maker asks for a score, it decides.
            if ($package->passing_score !== null && $score !== null && ($data['completion'] === 'completed' || $data['success'] !== 'unknown')) {
                $data['success'] = $score >= $package->passing_score ? 'passed' : 'failed';
            }

            $state->forceFill(['completion' => $data['completion'], 'success' => $data['success'], 'score' => $score === null ? null : (int) floor($score)])->save();
            $isDone = $data['success'] === 'passed' || ($data['completion'] === 'completed' && $data['success'] !== 'failed');

            if ($isDone) {
                $this->record->save($enrollment, $lesson, true);
                $this->finish->whenComplete($enrollment, $user);
            }

            return $isDone;
        });
    }
}
