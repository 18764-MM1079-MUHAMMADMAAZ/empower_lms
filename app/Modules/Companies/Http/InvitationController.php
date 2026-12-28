<?php

namespace App\Modules\Companies\Http;

use App\Http\Controllers\Controller;
use App\Modules\Companies\Models\Invitation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvitationController extends Controller
{
    /** Session key of the invitation whose link was opened in this browser. */
    public const OPENED = 'opened_invitation';

    /** Opening uses nothing up: mail scanners open links too. */
    public function __invoke(Request $request, string $token): Response
    {
        $invitation = Invitation::findByToken($token);

        $invitation === null
            ? $request->session()->forget(self::OPENED)
            : $request->session()->put(self::OPENED, $invitation->id);

        return response()
            ->view('auth.invitation', ['invitation' => $invitation], $invitation === null ? 404 : 200)
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }
}
