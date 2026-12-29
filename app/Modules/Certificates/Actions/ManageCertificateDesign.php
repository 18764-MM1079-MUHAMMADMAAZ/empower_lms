<?php

namespace App\Modules\Certificates\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Certificates\Data\CertificateLayout;
use App\Modules\Certificates\Models\CertificateDesign;
use App\Modules\Certificates\Models\CertificateDesignVersion;
use App\Modules\Certificates\Models\CertificateSetting;
use App\Modules\Certificates\Services\BackgroundInspector;
use App\Modules\Certificates\Services\CertificatePdf;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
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
    public function __construct(private readonly PlatformAccess $platform, private readonly AuditLogger $audit, private readonly BackgroundInspector $inspector) {}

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
            return $change(null);
        }

        $kind = $this->inspector->inspect($file);
        $disk = Storage::disk(CertificatePdf::DISK);
        $path = $disk->putFileAs('certificate-backgrounds', $file, Str::random(40).'.'.$kind['extension']);

        if ($path === false) {
            throw ValidationException::withMessages(['background' => 'The picture could not be stored. Try again.']);
        }

        try {
            return $change(['path' => $path, 'mime' => $kind['mime']]);
        } catch (Throwable $e) {
            rescue(fn () => $disk->delete($path));

            throw $e;
        }
    }

    private function validName(string $name, ?int $except = null): string
    {
        return Validator::make(['name' => trim($name)], ['name' => ['required', 'string', 'max:100', Rule::unique('certificate_designs', 'name')->ignore($except)]])->validate()['name'];
    }

    private function authorize(?User $by): void
    {
        if ($by !== null && ! $this->platform->isAdmin($by)) {
            throw new AuthorizationException;
        }
    }
}
