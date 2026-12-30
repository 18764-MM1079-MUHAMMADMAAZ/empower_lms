<?php

namespace App\Modules\Certificates\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Certificates\Data\CertificateLayout;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Certificates\Models\CertificateDesignVersion;
use App\Modules\Certificates\Models\CertificateSetting;
use App\Modules\Certificates\Services\CertificatePdf;
use App\Modules\Integrations\Moodle\Enums\MoodleRecordKind;
use App\Modules\Integrations\Moodle\Models\MoodleRecord;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\PictureInspector;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** What platform admins do with certificates. Without a person it is the server console that acts. */
class ManageCertificateDesign
{
    private const TAKEN = 'Another design has this name. Please choose another one.';

    public function __construct(private readonly PlatformAccess $platform, private readonly AuditLogger $audit, private readonly PictureInspector $inspector) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(string $name, ?User $by, ?CertificateLayout $layout = null, ?UploadedFile $background = null): CertificateDesign
    {
        $this->authorize($by);
        $name = $this->validName($name);

        return $this->withPicture($background, fn (?array $picture): CertificateDesign => DB::transaction(function () use ($name, $by, $layout, $picture): CertificateDesign {
            $design = (new CertificateDesign)->forceFill(['name' => $name]);
            $design->save();
            $this->addVersion($design, 1, $layout ?? CertificateLayout::starter(), $picture, $by);
            $this->audit->record(AuditAction::CertificateDesignCreated, $design, actor: $by, after: ['name' => $name]);

            return $design;
        }));
    }

    /**
     * Keeps every earlier version. Certificates that are issued from now on get the new one.
     *
     * @param  int  $basedOn  the version that the person had in front of them
     * @param  UploadedFile|false|null  $background  null keeps the picture, false removes it
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function save(CertificateDesign $design, int $basedOn, string $name, CertificateLayout $layout, UploadedFile|false|null $background, User $by): CertificateDesignVersion
    {
        $this->authorize($by);
        $name = $this->validName($name, $design->id);

        return $this->withPicture($background ?: null, fn (?array $picture): CertificateDesignVersion => DB::transaction(function () use ($design, $basedOn, $name, $layout, $background, $picture, $by): CertificateDesignVersion {
            $design = CertificateDesign::query()->lockForUpdate()->findOrFail($design->id);
            $current = $design->versions()->latest('id')->firstOrFail();

            if ($current->id !== $basedOn) {
                throw ValidationException::withMessages(['name' => 'Someone else has changed this design since you opened it. Open it again to see their version.']);
            }

            $before = ['name' => $design->name, 'version' => $current->version];

            if ($background === null && $current->background_path !== null) {
                $picture = ['path' => $current->background_path, 'mime' => $current->background_mime];
            }

            if ($layout->toArray() != $current->layout()->toArray() || ($picture['path'] ?? null) !== $current->background_path) {
                $current = $this->addVersion($design, $current->version + 1, $layout, $picture, $by);
            }

            $design->forceFill(['name' => $name])->save();
            $after = ['name' => $name, 'version' => $current->version];

            if ($after !== $before) {
                $this->audit->record(AuditAction::CertificateDesignChanged, $design, actor: $by, before: $before, after: $after);
            }

            return $current;
        }));
    }

    /**
     * Courses with an archived design give the standard one until it is restored.
     *
     * @throws AuthorizationException
     */
    public function archive(CertificateDesign $design, bool $archived, User $by): void
    {
        $this->authorize($by);

        DB::transaction(function () use ($design, $archived, $by): void {
            $design = CertificateDesign::query()->lockForUpdate()->findOrFail($design->id);

            if (($design->archived_at !== null) === $archived) {
                return;
            }

            $design->forceFill(['archived_at' => $archived ? now() : null])->save();
            $this->audit->record(AuditAction::CertificateDesignChanged, $design, actor: $by, before: ['archived' => ! $archived], after: ['archived' => $archived]);
        });
    }

    /** Why it cannot be deleted, or null when it can. */
    public function obstacle(CertificateDesign $design): ?string
    {
        return match (true) {
            Certificate::query()->whereIn('certificate_design_version_id', $design->versions()->select('id'))->exists() => 'Certificates were issued with this design and keep their look, so it can only be archived.',
            $design->courses()->exists() => 'A course uses this design. Choose another one there first.',
            CertificateSetting::query()->where('standard_design_id', $design->id)->exists() => 'This is the standard design. Choose another one first.',
            default => null,
        };
    }

    /**
     * Only a design that was never used.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function delete(CertificateDesign $design, User $by): void
    {
        $this->authorize($by);

        $pictures = DB::transaction(function () use ($design, $by): array {
            $design = CertificateDesign::query()->lockForUpdate()->findOrFail($design->id);
            $obstacle = $this->obstacle($design);

            if ($obstacle !== null) {
                throw ValidationException::withMessages(['delete' => $obstacle]);
            }

            $pictures = $design->versions()->whereNotNull('background_path')->distinct()->pluck('background_path')->all();
            // The model refuses this for the sake of issued certificates. There are none.
            $design->versions()->toBase()->delete();
            // Otherwise a later import would look for a design that is gone.
            MoodleRecord::query()->where('kind', MoodleRecordKind::CertificateDesign)->where('record_id', $design->id)->delete();
            $design->delete();
            $this->audit->record(AuditAction::CertificateDesignDeleted, $design, actor: $by, before: ['name' => $design->name]);

            return $pictures;
        });

        foreach ($pictures as $path) {
            rescue(fn () => Storage::disk(CertificatePdf::DISK)->delete($path));
        }
    }

    /**
     * @param  int|null  $standardDesignId  for courses that chose none; null is the design that is built in
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function changeSettings(bool $publicVerification, ?int $standardDesignId, User $by): void
    {
        $this->authorize($by);

        DB::transaction(function () use ($publicVerification, $standardDesignId, $by): void {
            if ($standardDesignId !== null && CertificateDesign::query()->active()->lockForUpdate()->find($standardDesignId) === null) {
                throw ValidationException::withMessages(['standard' => 'Choose a design from the list.']);
            }

            $settings = CertificateSetting::current();
            $before = $settings->only(['public_verification', 'standard_design_id']);
            $after = ['public_verification' => $publicVerification, 'standard_design_id' => $standardDesignId];
            $isNew = ! $settings->exists;
            $settings->forceFill($after)->save();

            if ($isNew || $before !== $after) {
                $this->audit->record(AuditAction::CertificateSettingsChanged, $settings, actor: $by, before: $before, after: $after);
            }
        });
    }

    /** @param  array{path: string, mime: string}|null  $picture */
    private function addVersion(CertificateDesign $design, int $number, CertificateLayout $layout, ?array $picture, ?User $by): CertificateDesignVersion
    {
        $version = (new CertificateDesignVersion)->forceFill([
            'certificate_design_id' => $design->id,
            'version' => $number,
            'layout' => $layout->toArray(),
            'background_path' => $picture['path'] ?? null,
            'background_mime' => $picture['mime'] ?? null,
            'created_by' => $by?->id,
        ]);
        $version->save();

        return $version;
    }

    /**
     * Stores the picture, and removes it again when the change fails.
     *
     * @template T
     *
     * @param  callable(array{path: string, mime: string}|null): T  $change
     * @return T
     */
    private function withPicture(?UploadedFile $file, callable $change): mixed
    {
        if ($file === null) {
            return $this->withoutTwin($change, null);
        }

        $kind = $this->inspector->inspect($file, 'background');
        $disk = Storage::disk(CertificatePdf::DISK);
        $path = $disk->putFileAs('certificate-backgrounds', $file, Str::random(40).'.'.$kind['extension']);

        if ($path === false) {
            throw ValidationException::withMessages(['background' => 'The picture could not be stored. Try again.']);
        }

        try {
            return $this->withoutTwin($change, ['path' => $path, 'mime' => $kind['mime']]);
        } catch (Throwable $e) {
            rescue(fn () => $disk->delete($path));

            throw $e;
        }
    }

    /**
     * Two people can save the same name at the same moment. The database lets only one of them.
     *
     * @template T
     *
     * @param  callable(array{path: string, mime: string}|null): T  $change
     * @param  array{path: string, mime: string}|null  $picture
     * @return T
     */
    private function withoutTwin(callable $change, ?array $picture): mixed
    {
        try {
            return $change($picture);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => self::TAKEN]);
        }
    }

    private function validName(string $name, ?int $except = null): string
    {
        return Validator::make(['name' => trim($name)], ['name' => ['required', 'string', 'max:100', Rule::unique('certificate_designs', 'name')->ignore($except)]], ['name.unique' => self::TAKEN])->validate()['name'];
    }

    private function authorize(?User $by): void
    {
        if ($by !== null && ! $this->platform->allows($by, PlatformPermission::Certificates)) {
            throw new AuthorizationException;
        }
    }
}
