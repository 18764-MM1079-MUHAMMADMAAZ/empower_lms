<?php

namespace App\Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Companies\Http\InvitationController;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Identity\Actions\RecordMarketplaceSignIn;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Data\MarketplacePractice;
use App\Modules\Identity\Enums\SignInFailure;
use App\Modules\Identity\Exceptions\SignInFailed;
use App\Modules\Identity\Services\MarketplaceSignIn;
use App\Modules\Roles\Actions\FollowPartnerAdmin;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class MarketplaceSignInController extends Controller
{
    /** Session key of a verified identity that has not joined its practice in the LMS yet. */
    public const PENDING_IDENTITY = 'pending_identity';

    /** When the Marketplace confirmed that identity, as a timestamp. */
    public const PENDING_SINCE = 'pending_since';

    private const int PENDING_MINUTES = 30;

    public function __construct(private readonly MarketplaceSignIn $signIn, private readonly CompanyContext $context) {}

    public function redirect(Request $request): RedirectResponse|Response
    {
        try {
            return redirect()->away($this->signIn->start($request->session()));
        } catch (SignInFailed $e) {
            return $this->failed($e);
        }
    }

    public function callback(Request $request, RecordMarketplaceSignIn $recordSignIn, FollowPartnerAdmin $followPartnerAdmin): RedirectResponse|Response
    {
        $state = $request->query('state');
        $code = $request->query('code');

        try {
            $identity = $this->signIn->finish($request->session(), is_string($state) ? $state : '', is_string($code) ? $code : null);
            $user = $recordSignIn->handle($identity);
        } catch (SignInFailed $e) {
            return $this->failed($e);
        }

        // A new person in this browser: only where they were going and the invitation they opened
        // carry over. The invitation works for its own practice alone.
        $intended = $request->session()->pull('url.intended');
        $invitationId = $request->session()->pull(InvitationController::OPENED);
        Auth::logout();
        $request->session()->invalidate();

        if ($user !== null) {
            Auth::login($user);

            $member = $identity->practice === null ? null : $this->membership($user, $identity->practice);

            if ($identity->practice === null || $member !== null) {
                if ($member !== null) {
                    $followPartnerAdmin->handle($member, $identity);
                    $this->context->openPractice($user, $identity->practice);
                }

                return redirect()->to($intended ?? route('dashboard'));
            }
        }

        $request->session()->put([self::PENDING_IDENTITY => $identity->toClaims(), self::PENDING_SINCE => now()->getTimestamp()]);

        if ($invitationId !== null) {
            $request->session()->put(InvitationController::OPENED, $invitationId);
        }

        return redirect()->route('onboarding');
    }

    /** Null without a sign-in, or when it is so long ago that the person has to prove who they are again. */
    public static function pendingIdentity(): ?MarketplaceIdentity
    {
        $claims = session(self::PENDING_IDENTITY);
        $isRecent = (int) session(self::PENDING_SINCE) > now()->subMinutes(self::PENDING_MINUTES)->getTimestamp();

        return is_array($claims) && $isRecent ? MarketplaceIdentity::fromClaims($claims) : null;
    }

    /** Suspended members count too: they must not go through onboarding again. People from Moodle go through it once. */
    private function membership(User $user, MarketplacePractice $practice): ?CompanyMember
    {
        return $user->memberships()->where('has_arrived', true)->whereHas('company', fn (Builder $company) => $company
            ->where('partner', $practice->partner)->where('external_practice_id', $practice->id))->first();
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('signed-out');
    }

    public function signedOut(): View
    {
        $url = MarketplaceSignIn::isConfigured()
            ? config('marketplace.oidc.logout_url').'?'.http_build_query(['post_logout_redirect_uri' => route('home')])
            : null;

        return view('auth.signed-out', ['marketplaceLogoutUrl' => $url]);
    }

    private function failed(SignInFailed $e): Response
    {
        Log::warning('Marketplace sign-in failed.', ['reason' => $e->failure->value, 'detail' => $e->detail]);

        return response()->view('auth.sign-in-failed', [
            'message' => $e->failure->message(),
            'canRetry' => $e->failure !== SignInFailure::NotConfigured,
        ], $e->failure->httpStatus());
    }
}
