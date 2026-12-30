<?php

namespace App\Modules\Policies\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Courses\Services\LessonFileInspector;
use App\Modules\Courses\Services\LessonText;
use App\Modules\Policies\Jobs\AskForPolicy;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Models\PolicyVersion;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Platform admins keep the policies of Empower, a Practice Admin those of the own practice: the same people as for courses. */
class ManagePolicy
{
    public function __construct(
        private readonly CourseAccess $access,
        private readonly LessonText $text,
        private readonly LessonFileInspector $inspector,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  int|null  $companyId  null for a policy of Empower
     *
     * @throws AuthorizationException
     */
    public function create(?int $companyId, string $title, User $by): Policy
    {
        $this->access->authorize($by, $companyId, PlatformPermission::Policies);

        return DB::transaction(function () use ($companyId, $title, $by): Policy {
            $policy = (new Policy)->forceFill(['owner_company_id' => $companyId, 'title' => trim($title)]);
            $policy->save();
            $this->audit->record(AuditAction::PolicyCreated, $policy, $companyId, $by, after: ['title' => $policy->title]);

            return $policy;
        });
    }

    /**
     * Changes the text that admins work on. People see it once it is published.
     *
     * @param  UploadedFile|false|null  $file  a new PDF; false for none; null keeps the one there is
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function save(Policy $policy, string $title, string $body, UploadedFile|false|null $file, User $by): void
    {
        $this->access->authorize($by, $policy->owner_company_id, PlatformPermission::Policies);

        if (strlen($body) > LessonText::MAX_BYTES) {
            throw ValidationException::withMessages(['body' => 'This text is too long. Add it as a PDF instead.']);
        }

        $clean = $this->text->clean($body);
        $stored = match (true) {
            $file === null => [],
            $file === false => ['file_path' => null, 'file_name' => null],
            default => $this->store($file),
        };

        try {
            DB::transaction(function () use ($policy, $title, $clean, $stored, $by): void {
                $policy = $this->locked($policy, $by);
                $old = $policy->file_path;
                $policy->forceFill(['title' => trim($title), 'body' => $this->text->isEmpty($clean) ? null : $clean, ...$stored])->save();
                $this->audit->record(AuditAction::PolicyChanged, $policy, $policy->owner_company_id, $by, after: ['title' => $policy->title, 'file' => $policy->file_name]);
                $this->drop($policy, $old);
            });
        } catch (Throwable $e) {
            if (isset($stored['file_path'])) {
                rescue(fn () => Storage::disk(Policy::DISK)->delete($stored['file_path']));
            }

            throw $e;
        }
    }

    /**
     * @param  bool  $asksAgain  whether people who confirmed an earlier version must confirm this one too
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function publish(Policy $policy, bool $asksAgain, User $by): void
    {
        DB::transaction(function () use ($policy, $asksAgain, $by): void {
            $policy = $this->locked($policy, $by);

            if ($policy->body === null && $policy->file_path === null) {
                throw ValidationException::withMessages(['status' => 'Write the text or add a PDF before you publish this policy.']);
            }

            if ($policy->isAheadOfPeople()) {
                $number = (int) $policy->current_version + 1;
                (new PolicyVersion)->forceFill([
                    'policy_id' => $policy->id, 'number' => $number, ...$policy->only(['title', 'body', 'file_path', 'file_name']), 'published_by' => $by->id, 'published_at' => now(),
                ])->save();
                $policy->forceFill(['current_version' => $number]);

                if ($asksAgain || $number === 1) {
                    $policy->forceFill(['needed_version' => $number, 'needed_since' => now()]);
                }
            } elseif ($policy->status === CourseStatus::Published) {
                throw ValidationException::withMessages(['status' => 'Nothing has changed since you published this policy.']);
            }

            $policy->forceFill(['status' => CourseStatus::Published])->save();
            $this->audit->record(AuditAction::PolicyPublished, $policy, $policy->owner_company_id, $by, after: $policy->only(['current_version', 'needed_version']));

            if ($policy->needed_version === $policy->current_version) {
                AskForPolicy::everywhere($policy);
            }
        });
    }

    /** @throws AuthorizationException */
    public function archive(Policy $policy, User $by): void
    {
        DB::transaction(function () use ($policy, $by): void {
            $policy = $this->locked($policy, $by);

            if ($policy->status === CourseStatus::Published) {
                $policy->forceFill(['status' => CourseStatus::Archived])->save();
                $this->audit->record(AuditAction::PolicyArchived, $policy, $policy->owner_company_id, $by);
            }
        });
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function delete(Policy $policy, User $by): void
    {
        DB::transaction(function () use ($policy, $by): void {
            $policy = $this->locked($policy, $by);

            if ($policy->current_version !== null) {
                throw ValidationException::withMessages(['status' => 'This policy was published, so it can only be archived.']);
            }

            $policy->delete();
            $this->audit->record(AuditAction::PolicyDeleted, $policy, $policy->owner_company_id, $by, before: ['title' => $policy->title]);
            $this->drop(null, $policy->file_path);
        });
    }

    /** Deletes a file that neither the policy nor one of its versions needs any more. */
    private function drop(?Policy $policy, ?string $path): void
    {
        if ($path !== null && $policy?->file_path !== $path && PolicyVersion::query()->where('file_path', $path)->doesntExist()) {
            DB::afterCommit(fn () => rescue(fn () => Storage::disk(Policy::DISK)->delete($path)));
        }
    }

    /**
     * @return array{file_path: string, file_name: string}
     *
     * @throws ValidationException
     */
    private function store(UploadedFile $file): array
    {
        $kind = $this->inspector->inspect($file, LessonType::Pdf);
        $path = Storage::disk(Policy::DISK)->putFileAs('policies', $file, Str::random(40).'.'.$kind['extension']);

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be stored. Try again.']);
        }

        return ['file_path' => $path, 'file_name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'policy', 200, '').'.pdf'];
    }

    /** @throws AuthorizationException */
    private function locked(Policy $policy, User $by): Policy
    {
        $policy = Policy::query()->lockForUpdate()->findOrFail($policy->id);
        $this->access->authorize($by, $policy->owner_company_id, PlatformPermission::Policies);

        return $policy;
    }
}
