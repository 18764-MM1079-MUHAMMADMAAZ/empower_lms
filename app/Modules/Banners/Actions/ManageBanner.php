<?php

namespace App\Modules\Banners\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Banners\Models\Banner;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use App\Support\PictureInspector;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** What platform admins do with banners. Without a person it is the server console that acts. */
class ManageBanner
{
    public const int MIN_WIDTH = 1200;

    public function __construct(private readonly PlatformAccess $platform, private readonly AuditLogger $audit, private readonly PictureInspector $inspector) {}

    /**
     * @param  Banner|null  $banner  null for a new one, which comes last
     * @param  UploadedFile|null  $picture  null keeps the picture of an existing banner
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function save(?Banner $banner, string $name, string $description, ?string $link, bool $isShown, ?UploadedFile $picture, ?User $by): Banner
    {
        $this->authorize($by);
        $details = Validator::make(
            ['name' => trim($name), 'description' => trim($description), 'link' => trim((string) $link) ?: null, 'picture' => $picture],
            ['name' => ['required', 'string', 'max:100'], 'description' => ['required', 'string', 'max:500'], 'link' => ['nullable', 'string', 'max:500', 'url:https'], 'picture' => [$banner === null ? 'required' : 'nullable']],
            ['picture.required' => 'Choose a picture.', 'link.url' => 'Enter a full address that starts with https://.'],
        )->safe()->only(['name', 'description', 'link']) + ['is_shown' => $isShown];

        $stored = $picture === null ? [] : $this->store($picture);
        $replaced = null;

        try {
            $saved = DB::transaction(function () use ($banner, $details, $stored, $by, &$replaced): Banner {
                if ($banner === null) {
                    $banner = (new Banner)->forceFill([...$details, ...$stored, 'position' => (int) Banner::query()->lockForUpdate()->max('position') + 1]);
                    $banner->save();
                    $this->audit->record(AuditAction::BannerCreated, $banner, actor: $by, after: $details);

                    return $banner;
                }

                $banner = Banner::query()->lockForUpdate()->findOrFail($banner->id);
                $replaced = $stored === [] ? null : $banner->picture_path;
                $banner->forceFill([...$details, ...$stored]);
                $changed = $banner->getDirty();

                if ($changed !== []) {
                    $before = array_intersect_key($banner->getOriginal(), $changed);
                    $banner->save();
                    $this->audit->record(AuditAction::BannerChanged, $banner, actor: $by, before: $before, after: $changed);
                }

                return $banner;
            });
        } catch (Throwable $e) {
            if ($stored !== []) {
                rescue(fn () => Storage::disk(Banner::DISK)->delete($stored['picture_path']));
            }

            throw $e;
        }

        if ($replaced !== null) {
            rescue(fn () => Storage::disk(Banner::DISK)->delete($replaced));
        }

        return $saved;
    }

    /** @throws AuthorizationException */
    public function show(Banner $banner, bool $isShown, User $by): void
    {
        $this->authorize($by);

        DB::transaction(function () use ($banner, $isShown, $by): void {
            $banner = Banner::query()->lockForUpdate()->findOrFail($banner->id);

            if ($banner->is_shown !== $isShown) {
                $banner->forceFill(['is_shown' => $isShown])->save();
                $this->audit->record(AuditAction::BannerChanged, $banner, actor: $by, before: ['is_shown' => ! $isShown], after: ['is_shown' => $isShown]);
            }
        });
    }

    /**
     * Changes places with the one before it. The first one stays where it is.
     *
     * @throws AuthorizationException
     */
    public function moveUp(Banner $banner, User $by): void
    {
        $this->authorize($by);

        DB::transaction(function () use ($banner, $by): void {
            $banners = Banner::query()->inOrder()->lockForUpdate()->get();
            $index = $banners->search(fn (Banner $other): bool => $other->id === $banner->id);

            if ($index === false || $index === 0) {
                return;
            }

            [$previous, $current] = [$banners[$index - 1], $banners[$index]];
            [$from, $to] = [$current->position, $previous->position];
            $previous->forceFill(['position' => $from])->save();
            $current->forceFill(['position' => $to])->save();
            $this->audit->record(AuditAction::BannerChanged, $current, actor: $by, before: ['position' => $from], after: ['position' => $to]);
        });
    }

    /** @throws AuthorizationException */
    public function delete(Banner $banner, User $by): void
    {
        $this->authorize($by);

        DB::transaction(function () use ($banner, $by): void {
            $banner = Banner::query()->lockForUpdate()->findOrFail($banner->id);
            $banner->delete();
            $this->audit->record(AuditAction::BannerDeleted, $banner, actor: $by, before: ['name' => $banner->name]);
        });

        rescue(fn () => Storage::disk(Banner::DISK)->delete($banner->picture_path));
    }

    /**
     * @return array{picture_path: string, picture_mime: string, width: int, height: int}
     *
     * @throws ValidationException
     */
    private function store(UploadedFile $picture): array
    {
        $kind = $this->inspector->inspect($picture, 'picture');

        // A tall picture would push the courses off the screen.
        if ($kind['width'] < self::MIN_WIDTH || $kind['width'] < 3 * $kind['height']) {
            throw ValidationException::withMessages(['picture' => 'The picture must be at least '.self::MIN_WIDTH.' pixels wide, and at least three times as wide as it is high.']);
        }

        $path = Storage::disk(Banner::DISK)->putFileAs('banners', $picture, Str::random(40).'.'.$kind['extension']);

        if ($path === false) {
            throw ValidationException::withMessages(['picture' => 'The picture could not be stored. Try again.']);
        }

        return ['picture_path' => $path, 'picture_mime' => $kind['mime'], 'width' => $kind['width'], 'height' => $kind['height']];
    }

    private function authorize(?User $by): void
    {
        if ($by !== null && ! $this->platform->allows($by, PlatformPermission::Banners)) {
            throw new AuthorizationException;
        }
    }
}
