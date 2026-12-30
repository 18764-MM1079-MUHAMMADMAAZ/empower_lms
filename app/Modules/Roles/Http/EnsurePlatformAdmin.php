<?php

namespace App\Modules\Roles\Http;

use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets Super Admins on every Platform page, and sub-admins on the pages of their permissions. */
class EnsurePlatformAdmin
{
    public function __construct(private readonly PlatformAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $permission = PlatformPermission::ofRoute($request->route()?->getName());

        abort_unless($user !== null && ($permission === null ? $this->access->isAdmin($user) : $this->access->allows($user, $permission)), 404);

        return $next($request);
    }
}
