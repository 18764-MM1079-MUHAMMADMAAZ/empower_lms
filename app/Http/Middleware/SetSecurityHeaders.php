<?php

namespace App\Http\Middleware;

use App\Modules\Courses\Data\VideoLink;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Limits what a page may embed, and who may embed our pages. */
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

        return $response;
    }
}
