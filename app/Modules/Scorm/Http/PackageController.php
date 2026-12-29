<?php

namespace App\Modules\Scorm\Http;

use App\Http\Controllers\Controller;
use App\Modules\Scorm\Services\PackageFiles;
use App\Modules\Scorm\Services\PackageLink;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Runs on the content host, without a session. The signed address is the permission, see PackageLink. */
class PackageController extends Controller
{
    public function player(string $token, PackageLink $links): Response
    {
        [$package, $parent] = $links->open($token) ?? abort(404);

        return response()->view('scorm.player', ['package' => $package, 'parent' => $parent, 'token' => $token])->withHeaders($this->headers($parent));
    }

    public function file(string $token, string $path, PackageLink $links, PackageFiles $files): BinaryFileResponse
    {
        [$package, $parent] = $links->open($token) ?? abort(404);
        [$file, $type] = $files->find($package->folder, $path) ?? abort(404);

        return response()->file($file, ['Content-Type' => $type, ...$this->headers($parent)]);
    }

    /**
     * Only the LMS may show it. A package may load pictures and videos from elsewhere, but not send there what people do.
     *
     * @return array<string, string>
     */
    private function headers(string $parent): array
    {
        return [
            'Content-Security-Policy' => "frame-ancestors 'self' {$parent}; connect-src 'self' data: blob:; form-action 'self'; object-src 'none'; base-uri 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cache-Control' => 'private, max-age=3600',
        ];
    }
}
