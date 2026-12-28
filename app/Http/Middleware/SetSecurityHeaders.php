<?php

namespace App\Http\Middleware;

use App\Modules\Courses\Data\VideoLink;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Limits what a page may embed and use, and who may embed our pages. */
class SetSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "frame-src 'self' ".implode(' ', VideoLink::PLAYER_ORIGINS),
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
        ]));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        // Some pages allow less. The video players refuse to work without any origin.
        $response->headers->set('Referrer-Policy', $response->headers->get('Referrer-Policy', 'strict-origin-when-cross-origin'));

        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
