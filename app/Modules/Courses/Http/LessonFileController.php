<?php

namespace App\Modules\Courses\Http;

use App\Http\Controllers\Controller;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Services\CourseEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** The only way to a course file. Access is checked for every request, also for each part of a video. */
class LessonFileController extends Controller
{
    public function __invoke(Request $request, LessonFile $file, CourseAccess $access, CourseEntry $entry, CompanyContext $context): BinaryFileResponse
    {
        $lesson = $file->lesson()->with('course')->first();
        abort_if($lesson === null, 404);

        [$user, $company] = [$request->user(), $context->current()];
        abort_unless($access->canPreview($user, $lesson->course, $company) || ($company !== null && $entry->canOpen($user, $company, $lesson->course)), 404);

        $disk = Storage::disk('lessons');
        abort_unless($disk->exists($file->path), 404);

        $fallback = str_replace(['%', '/', '\\'], '', Str::ascii($file->original_name));

        return response()->file($disk->path($file->path), [
            'Content-Type' => $file->mime,
            'Content-Disposition' => HeaderUtils::makeDisposition($lesson->type === LessonType::Document ? 'attachment' : 'inline', str_replace(['/', '\\'], '', $file->original_name), $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
