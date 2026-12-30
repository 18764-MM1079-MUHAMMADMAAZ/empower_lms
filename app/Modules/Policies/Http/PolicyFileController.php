<?php

namespace App\Modules\Policies\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Models\PolicyVersion;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

class PolicyFileController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly CourseAccess $access) {}

    /** The PDF that people read now, for everyone it is for. */
    public function current(Request $request, PolicyVersion $version): BinaryFileResponse
    {
        $company = $this->context->current();
        $isForThem = $company !== null && Policy::query()->inForceFor($company)->whereKey($version->policy_id)->where('current_version', $version->number)->exists();
        abort_unless($isForThem || $this->manages($request->user(), $version->policy()->firstOrFail()), 404);

        return $this->send($version->file_path, $version->file_name);
    }

    /** The PDF that admins work on. */
    public function draft(Request $request, Policy $policy): BinaryFileResponse
    {
        abort_unless($this->manages($request->user(), $policy), 404);

        return $this->send($policy->file_path, $policy->file_name);
    }

    private function manages(User $user, Policy $policy): bool
    {
        return ($policy->owner_company_id === null || $policy->owner_company_id === $this->context->current()?->id) && $this->access->canManage($user, $policy->owner_company_id, PlatformPermission::Policies);
    }

    private function send(?string $path, ?string $name): BinaryFileResponse
    {
        $disk = Storage::disk(Policy::DISK);
        abort_unless($path !== null && $disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', str_replace(['/', '\\'], '', $name), str_replace(['%', '/', '\\'], '', Str::ascii($name))),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
