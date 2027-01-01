<?php

namespace App\Modules\Courses\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseImageController extends Controller
{
    public function __construct(private readonly CourseAccess $access) {}

    /** The cut picture, for those who have the course in one of their lists. */
    public function show(Request $request, Course $course, CompanyContext $context): StreamedResponse
    {
        abort_unless($this->maySee($request->user(), $course, $context->current()), 404);

        return $this->file($course->image_path, 'private, max-age=604800');
    }

    /** The picture before it was cut, only for those who may cut it again. */
    public function original(Request $request, Course $course): StreamedResponse
    {
        abort_unless($this->access->canManage($request->user(), $course->owner_company_id, PlatformPermission::Courses), 404);

        return $this->file($course->image_original_path, 'private, no-store');
    }

    private function maySee(User $user, Course $course, ?Company $open): bool
    {
        return $this->access->canManage($user, $course->owner_company_id, PlatformPermission::Courses)
            || Enrollment::query()->where('course_id', $course->id)->whereRelation('member', 'user_id', $user->id)->exists()
            || ($open !== null && $this->access->canManage($user, $open->id, PlatformPermission::Courses) && Course::query()->availableTo($open)->whereKey($course->id)->exists());
    }

    private function file(?string $path, string $cache): StreamedResponse
    {
        $disk = Storage::disk(Course::IMAGE_DISK);
        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->response($path, headers: ['Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg', 'Cache-Control' => $cache]);
    }
}
