<?php

namespace App\Modules\Banners\Http;

use App\Http\Controllers\Controller;
use App\Modules\Banners\Models\Banner;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BannerController extends Controller
{
    /** The picture, for everyone who is signed in; one that is hidden only for platform admins. */
    public function __invoke(Request $request, Banner $banner, PlatformAccess $platform): StreamedResponse
    {
        $disk = Storage::disk(Banner::DISK);
        abort_unless(($banner->is_shown || $platform->allows($request->user(), PlatformPermission::Banners)) && $disk->exists($banner->picture_path), 404);

        return $disk->response($banner->picture_path, headers: ['Content-Type' => $banner->picture_mime, 'Cache-Control' => 'private, max-age=604800']);
    }
}
