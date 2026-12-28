<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Enums\SignInFailure;
use App\Modules\Identity\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Ends the session of someone who was blocked after signing in. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->status !== UserStatus::Blocked) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->view('auth.sign-in-failed', ['message' => SignInFailure::Blocked->message(), 'canRetry' => false], 403);
    }
}
