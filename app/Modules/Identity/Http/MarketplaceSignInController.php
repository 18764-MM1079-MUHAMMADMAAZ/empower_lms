<?php

namespace App\Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\RecordMarketplaceSignIn;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\SignInFailure;
use App\Modules\Identity\Exceptions\SignInFailed;
use App\Modules\Identity\Services\MarketplaceSignIn;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class MarketplaceSignInController extends Controller
{
    /** Session key of a verified identity that has no LMS account yet. */
    public const PENDING_IDENTITY = 'pending_identity';

    public function __construct(private readonly MarketplaceSignIn $signIn) {}

    public function redirect(Request $request): RedirectResponse|Response
    {
        try {
            return redirect()->away($this->signIn->start($request->session()));
        } catch (SignInFailed $e) {
            return $this->failed($e);
        }
    }

    public function callback(Request $request, RecordMarketplaceSignIn $recordSignIn): RedirectResponse|Response
    {
        $state = $request->query('state');
        $code = $request->query('code');

        try {
            $identity = $this->signIn->finish($request->session(), is_string($state) ? $state : '', is_string($code) ? $code : null);
            $user = $recordSignIn->handle($identity);
        } catch (SignInFailed $e) {
            return $this->failed($e);
        }

        // A new person in this browser: nothing of an earlier session may carry over.
        $intended = $request->session()->pull('url.intended');
        Auth::logout();
        $request->session()->invalidate();

        if ($user !== null) {
            Auth::login($user);

            return redirect()->to($intended ?? route('dashboard'));
        }

        $request->session()->put(self::PENDING_IDENTITY, $identity->toClaims());

        return redirect()->route('welcome');
    }

    /** Where a verified person without an LMS account lands, until onboarding (step 2.3) exists. */
    public function welcome(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('dashboard');
        }

        $claims = $request->session()->get(self::PENDING_IDENTITY);

        if (! is_array($claims)) {
            return redirect()->route('home');
        }

        $identity = MarketplaceIdentity::fromClaims($claims);

        return view('auth.welcome', ['name' => $identity->name, 'practice' => $identity->practice?->name]);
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
