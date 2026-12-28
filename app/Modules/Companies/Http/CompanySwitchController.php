<?php

namespace App\Modules\Companies\Http;

use App\Http\Controllers\Controller;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function choose(Request $request): View
    {
        return view('companies.choose', [
            'companies' => $this->context->availableTo($request->user())->get(),
            'suspendedIn' => $request->user()->memberships()->with('company')->where('membership_status', MembershipStatus::Suspended)->get()->pluck('company.name')->sort()->values(),
        ]);
    }

    public function switch(Request $request): RedirectResponse
    {
        $this->context->switchTo($request->user(), $request->integer('company'));

        return redirect()->route('dashboard');
    }
}
