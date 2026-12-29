<?php

namespace App\Modules\Policies\Actions;

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Notifications\PolicyToRead;
use App\Modules\Policies\Services\PolicyRecords;
use Illuminate\Support\Collection;

/** Asks people for policies they have not confirmed, with one email per person: about four times, then only the LMS shows it. */
class RemindOfPolicies
{
    private const int DAYS_BEFORE_THE_FIRST = 3;

    private const int WEEKS = 4;

    public function __construct(private readonly PolicyRecords $records) {}

    public function handle(Company $company): void
    {
        [$latest, $earliest] = [now()->subDays(self::DAYS_BEFORE_THE_FIRST), now()->subWeeks(self::WEEKS)->subDays(self::DAYS_BEFORE_THE_FIRST)];

        $this->ask($company, Policy::query()->inForceFor($company)->orderBy('title')->get(), fn (CompanyMember $member, Policy $policy): bool => $policy->needed_since->max($member->joined_at)->between($earliest, $latest));
    }

    /**
     * @param  Collection<int, Policy>  $policies
     * @param  callable(CompanyMember, Policy): bool|null  $isTime
     */
    public function ask(Company $company, Collection $policies, ?callable $isTime = null): void
    {
        $waiting = [];

        foreach ($policies as $policy) {
            $members = CompanyMember::query()->where('company_members.company_id', $company->id)->where('membership_status', MembershipStatus::Active)->whereRelation('user', 'status', UserStatus::Active);

            foreach ($this->records->membersWho($members, $policy, haveConfirmed: false)->get() as $member) {
                if ($isTime === null || $isTime($member, $policy)) {
                    $waiting[$member->id][] = $policy->title;
                }
            }
        }

        foreach (array_chunk($waiting, 200, true) as $chunk) {
            foreach (CompanyMember::query()->with('user')->findMany(array_keys($chunk)) as $member) {
                $member->user->notify(new PolicyToRead($company->id, $company->name, $chunk[$member->id]));
            }
        }
    }
}
