<?php

namespace App\Modules\Scorm\Services;

use Illuminate\Http\Request;

/**
 * The second address of the LMS, only for packages. They bring their own JavaScript. On the address
 * of the LMS it could do everything the signed-in person can do; on another one it cannot.
 */
class ContentHost
{
    /** For example https://content.example.com, or null while packages cannot be used. */
    public function origin(): ?string
    {
        $url = parse_url((string) config('courses.content_url'));

        if (! is_array($url) || ! in_array($url['scheme'] ?? '', ['http', 'https'], true) || ($url['host'] ?? '') === '' || isset($url['user'])) {
            return null;
        }

        // Another port is not enough: cookies are shared between ports.
        return strcasecmp($url['host'], (string) parse_url((string) config('app.url'), PHP_URL_HOST)) === 0
            ? null : strtolower($url['scheme'].'://'.$url['host']).(isset($url['port']) ? ':'.$url['port'] : '');
    }

    public function isSetUp(): bool
    {
        return $this->origin() !== null;
    }

    public function isAskedFor(Request $request): bool
    {
        $origin = $this->origin();

        return $origin !== null && strcasecmp($request->getHttpHost(), explode('://', $origin)[1]) === 0;
    }
}
