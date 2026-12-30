<?php

namespace App\Modules\Companies\Http;

use App\Http\Controllers\Controller;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function choose(Request $request, PlatformAccess $platform): View|RedirectResponse
    {
        $companies = $this->context->availableTo($request->user())->get();

        // Empower staff normally belong to no practice.
        if ($companies->isEmpty() && ($home = $platform->home($request->user())) !== null) {
            return redirect()->route($home);
        }

        return view('companies.choose', [
            'companies' => $companies,
            'suspendedIn' => $request->user()->memberships()->with('company')->where('membership_status', MembershipStatus::Suspended)->get()->pluck('company.name')->sort()->values(),
        ]);
    }

    public function switch(Request $request): RedirectResponse
    {
        $this->context->switchTo($request->user(), $request->integer('company'));

        return redirect()->route('dashboard');
    }
}
