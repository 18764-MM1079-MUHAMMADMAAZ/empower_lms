<?php

namespace App\Modules\Companies\Services;

use App\Models\User;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Data\MarketplacePractice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

/**
 * The company the signed-in user is working in. The session holds only a choice; the membership is
 * checked again every time it is read.
 */
class CompanyContext
{
    private const SESSION_KEY = 'company_id';

    /** @return Builder<Company> companies the user can work in now */
    public function availableTo(User $user): Builder
    {
        return Company::query()
            ->where('status', CompanyStatus::Active)
            ->whereHas('members', fn (Builder $member) => $member->where('user_id', $user->id)->where('membership_status', MembershipStatus::Active))
            ->orderBy('name')
            ->orderBy('id');
    }

    /** Null when the user has to choose first, or lost access to the company they had chosen. */
    public function current(): ?Company
    {
        $user = Auth::user();

        if ($user === null) {
            return null;
        }

        if (($chosen = Session::get(self::SESSION_KEY)) !== null) {
            return $this->availableTo($user)->find($chosen);
        }

        $companies = $this->availableTo($user)->limit(2)->get();

        if ($companies->count() !== 1) {
            return null;
        }

        Session::put(self::SESSION_KEY, $companies->first()->id);

        return $companies->first();
    }

    /** The ID may come from the browser: it only works for a company the user belongs to. */
    public function switchTo(User $user, int $companyId): Company
    {
        $company = $this->availableTo($user)->findOrFail($companyId);
        Session::put(self::SESSION_KEY, $company->id);

        return $company;
    }

    /** Opens the practice someone picked at the Marketplace, if they are active in it. */
    public function openPractice(User $user, MarketplacePractice $practice): void
    {
        $company = $this->availableTo($user)->where('partner', $practice->partner)->where('external_practice_id', $practice->id)->first();

        if ($company !== null) {
            Session::put(self::SESSION_KEY, $company->id);
        }
    }

    public function forget(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
