<?php

namespace App\Modules\Companies\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\PictureInspector;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Practice Admins change the logo of their own practice, platform admins that of any. */
class ChangeCompanyLogo
{
    public const int MIN_HEIGHT = 60;

    public const int MAX_SIDE = 2000;

    public function __construct(private readonly CompanyAccess $access, private readonly PlatformAccess $platform, private readonly AuditLogger $audit, private readonly PictureInspector $inspector) {}

    public function mayChange(User $user, int $companyId): bool
    {
        return $this->platform->allows($user, PlatformPermission::Companies) || $this->access->allows($user, $companyId, CompanyPermission::ManageMembers);
    }

    /**
     * @param  UploadedFile|null  $picture  null takes the logo away
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Company $company, ?UploadedFile $picture, User $by): void
    {
        $this->authorize($by, $company->id);
        $stored = $picture === null ? null : $this->store($picture);

        try {
            $old = DB::transaction(function () use ($company, $stored, $by): ?string {
                $company = Company::query()->lockForUpdate()->findOrFail($company->id);
                $this->authorize($by, $company->id);
                $old = $company->logo_path;

                if ($old !== null || $stored !== null) {
                    $company->forceFill($stored ?? ['logo_path' => null, 'logo_mime' => null])->save();
                    $this->audit->record(AuditAction::CompanyLogoChanged, $company, $company->id, $by, ['logo_path' => $old], ['logo_path' => $company->logo_path]);
                }

                return $old;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                rescue(fn () => Storage::disk(Company::LOGO_DISK)->delete($stored['logo_path']));
            }

            throw $e;
        }

        if ($old !== null) {
            rescue(fn () => Storage::disk(Company::LOGO_DISK)->delete($old));
        }
    }

    /**
     * @return array{logo_path: string, logo_mime: string}
     *
     * @throws ValidationException
     */
    private function store(UploadedFile $picture): array
    {
        $kind = $this->inspector->inspect($picture, 'picture');

        if ($kind['height'] < self::MIN_HEIGHT || max($kind['width'], $kind['height']) > self::MAX_SIDE) {
            throw ValidationException::withMessages(['picture' => 'The logo must be at least '.self::MIN_HEIGHT.' pixels high, and at most '.number_format(self::MAX_SIDE).' pixels wide and high.']);
        }

        if ($kind['width'] > 8 * $kind['height'] || $kind['height'] > 2 * $kind['width']) {
            throw ValidationException::withMessages(['picture' => 'This picture is too long and narrow to be read as a logo.']);
        }

        $path = Storage::disk(Company::LOGO_DISK)->putFileAs('logos', $picture, Str::random(40).'.'.$kind['extension']);

        if ($path === false) {
            throw ValidationException::withMessages(['picture' => 'The logo could not be stored. Try again.']);
        }

        return ['logo_path' => $path, 'logo_mime' => $kind['mime']];
    }

    /** @throws AuthorizationException */
    private function authorize(User $by, int $companyId): void
    {
        if (! $this->mayChange($by, $companyId)) {
            throw new AuthorizationException('You cannot change this practice.');
        }
    }
}
