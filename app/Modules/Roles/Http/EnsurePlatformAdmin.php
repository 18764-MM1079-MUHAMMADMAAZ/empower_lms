<?php

namespace App\Modules\Roles\Http;

use App\Modules\Roles\Services\PlatformAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function __construct(private readonly PlatformAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user() !== null && $this->access->isAdmin($request->user()), 404);

        return $next($request);
    }
}
