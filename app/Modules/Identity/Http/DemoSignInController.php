<?php

namespace App\Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signs a developer in as one of the made-up people of DemoSeeder, without the Marketplace. Works
 * only in the local environment, from the same computer. The routes are not registered elsewhere;
 * the check here also covers routes that were cached on a developer's machine.
 */
class DemoSignInController extends Controller
{
    /** ".test" is a reserved ending, so no real person has such an address. */
    private const DEMO_EMAILS = '%@demo.test';

    public function __construct(private readonly PlatformAccess $platform, private readonly CompanyAccess $access) {}

    public function choose(Request $request): View
    {
        $this->ensureLocal($request);

        $people = $this->demoUsers()->with(['memberships.company', 'memberships.trainingRole', 'memberships.user'])->orderBy('id')->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'isPlatformAdmin' => $this->platform->isAdmin($user),
                'places' => $user->memberships->map($this->describe(...))->all(),
            ])
            ->sortByDesc('isPlatformAdmin');

        return view('dev.sign-in', ['people' => $people]);
    }

    public function signIn(Request $request): RedirectResponse
    {
        $this->ensureLocal($request);

        $user = $this->demoUsers()->findOrFail($request->integer('user'));

        Auth::logout();
        $request->session()->invalidate();
        Auth::login($user);

        return redirect()->route($this->platform->isAdmin($user) ? 'platform.companies' : 'dashboard');
    }

    private function ensureLocal(Request $request): void
    {
        abort_unless(app()->isLocal() && in_array($request->ip(), ['127.0.0.1', '::1'], true), 404);
    }

    /** @return Builder<User> */
    private function demoUsers(): Builder
    {
        return User::query()->where('email', 'like', self::DEMO_EMAILS)->where('status', UserStatus::Active);
    }

    private function describe(CompanyMember $member): string
    {
        $roles = [$member->trainingRole?->name, ...array_map(fn ($role): string => $role->label(), $this->access->rolesOf($member))];

        return $member->company->name.': '.implode(', ', array_filter($roles));
    }
}
