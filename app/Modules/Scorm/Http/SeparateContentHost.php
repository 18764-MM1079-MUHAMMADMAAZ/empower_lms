<?php

namespace App\Modules\Scorm\Http;

use App\Modules\Scorm\Services\ContentHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The address for packages shows packages only, and no other address shows them. So nobody can sign in where their JavaScript runs. */
class SeparateContentHost
{
    public function __construct(private readonly ContentHost $host) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->host->isAskedFor($request) === $request->is('package/*') ? $next($request) : new Response('Not found.', 404, ['Content-Type' => 'text/plain']);
    }
}
