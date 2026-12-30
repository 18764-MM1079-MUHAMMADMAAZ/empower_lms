<?php

namespace App\Modules\Companies\Http;

use App\Http\Controllers\Controller;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyLogoController extends Controller
{
    /** The picture, for the people of the practice and for platform admins. */
    public function __invoke(Request $request, Company $company, CompanyContext $context, PlatformAccess $platform): StreamedResponse
    {
        $disk = Storage::disk(Company::LOGO_DISK);
        $maySee = $context->availableTo($request->user())->whereKey($company->id)->exists() || $platform->allows($request->user(), PlatformPermission::Companies);
        abort_unless($maySee && $company->logo_path !== null && $disk->exists($company->logo_path), 404);

        return $disk->response($company->logo_path, headers: ['Content-Type' => $company->logo_mime, 'Cache-Control' => 'private, max-age=604800']);
    }
}
