<?php

namespace App\Modules\Policies\Services;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Models\PolicyAcceptance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** Who has confirmed which policy. A confirmation counts until a version is published that asks everyone again. */
class PolicyRecords
{
    /** @return Builder<Policy> what this person still has to confirm */
    public function waiting(CompanyMember $member, Company $company): Builder
    {
        return Policy::query()->inForceFor($company)->whereNotExists($this->counting()->where('a.company_member_id', $member->id)->whereColumn('v.policy_id', 'policies.id')->whereColumn('v.number', '>=', 'policies.needed_version'));
    }

    /**
     * Narrows members, in "company_members", to those who have confirmed a policy or who still have to.
     *
     * @param  Builder<CompanyMember>  $members
     * @return Builder<CompanyMember>
     */
    public function membersWho(Builder $members, Policy $policy, bool $haveConfirmed): Builder
    {
        $confirmed = $this->counting()->whereColumn('a.company_member_id', 'company_members.id')->where('v.policy_id', $policy->id)->where('v.number', '>=', $policy->needed_version ?? 0);

        return $members->whereExists($confirmed, not: ! $haveConfirmed);
    }

    /**
     * The latest confirmation by each of these people.
     *
     * @param  list<int>  $memberIds
     * @return array<int, PolicyAcceptance> by member
     */
    public function latest(Policy $policy, array $memberIds): array
    {
        return PolicyAcceptance::query()->with('version')->whereIn('company_member_id', $memberIds)->whereRelation('version', 'policy_id', $policy->id)
            ->orderBy('policy_version_id')->get()->keyBy('company_member_id')->all();
    }

    private function counting(): QueryBuilder
    {
        return DB::table('policy_acceptances as a')->join('policy_versions as v', 'v.id', '=', 'a.policy_version_id')->selectRaw('1');
    }
}
