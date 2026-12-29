<?php

namespace App\Modules\Integrations\Marketplace\Services;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Entitlements\Data\EntitlementState;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Integrations\Marketplace\Data\EntitlementList;
use App\Modules\Integrations\Marketplace\Data\PracticeRecord;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationChange;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Compares a complete list with the LMS and says what would change. It changes nothing itself. */
class ReconciliationPlanner
{
    /**
     * @return array{
     *     changes: list<array{change: ReconciliationChange, companyId: int, subject: string, record: ?PracticeRecord, entitlement: ?CompanyEntitlement}>,
     *     unknown: int, before: int, losing: int
     * } "unknown" counts entitlements of practices that do not use the LMS yet, "before" the practices with access and "losing" those that would lose it
     */
    public function entitlements(EntitlementList $list, CarbonInterface $listedAt): array
    {
        $companies = Company::query()->whereNotNull('external_practice_id')->select(['id', 'partner', 'external_practice_id', 'external_version', 'status'])->get()->keyBy(fn (Company $company): string => $this->key($company->partner, $company->external_practice_id));
        $local = CompanyEntitlement::query()->get()->keyBy('external_entitlement_id');
        $changes = $newDetails = [];
        $unknown = 0;

        foreach ($list->entries as $record) {
            [$practice, $state] = [$record->practice, $record->entitlements[0]];
            $company = $companies->get($this->key($practice->partner, $practice->id));

            if ($company === null) {
                $unknown++;

                continue;
            }

            if ($record->version > $company->external_version && ! isset($newDetails[$company->id])) {
                $newDetails[$company->id] = true;
                $changes[] = ['change' => ReconciliationChange::PracticeChanged, 'companyId' => $company->id, 'subject' => $practice->id, 'record' => new PracticeRecord($practice, [], $record->version), 'entitlement' => null];
            }

            $entitlement = $local->get($state->externalId);
            $change = $this->compare($company, $entitlement, $state);

            if ($change !== null) {
                $changes[] = ['change' => $change, 'companyId' => $company->id, 'subject' => $state->externalId, 'record' => $record, 'entitlement' => $entitlement];
            }
        }

        foreach ($local as $entitlement) {
            // One that was reported after the list was made cannot be in it.
            if (! isset($list->entries[$entitlement->external_entitlement_id]) && $entitlement->missing_since === null && $entitlement->last_synced_at->lt($listedAt)) {
                $changes[] = ['change' => ReconciliationChange::Missing, 'companyId' => $entitlement->company_id, 'subject' => $entitlement->external_entitlement_id, 'record' => null, 'entitlement' => $entitlement];
            }
        }

        $active = $companies->where('status', CompanyStatus::Active)->pluck('id')->flip();
        $before = $this->withAccess($local)->intersectByKeys($active);
        $after = $this->withAccess($this->afterwards($local, $changes));

        return ['changes' => $changes, 'unknown' => $unknown, 'before' => $before->count(), 'losing' => $before->diffKeys($after)->count()];
    }

    /**
     * Whether so many would lose access that somebody has to look first. A single one is always normal.
     *
     * @param  int  $approved  how many a platform admin has seen and accepted
     */
    public function isTooMuch(int $losing, int $before, int $approved, bool $isListEmpty = false): bool
    {
        if ($losing <= $approved) {
            return false;
        }

        return $losing > max(1, intdiv($before * config('marketplace.reconcile.max_loss_percent'), 100)) || ($isListEmpty && $losing > 0);
    }

    private function compare(Company $company, ?CompanyEntitlement $entitlement, EntitlementState $state): ?ReconciliationChange
    {
        return match (true) {
            $entitlement === null => ReconciliationChange::Added,
            $entitlement->company_id !== $company->id => ReconciliationChange::AnotherCompany,
            // An event brought something newer after the list was made.
            $state->version < $entitlement->external_version => null,
            $entitlement->status === EntitlementStatus::Revoked && $state->status !== EntitlementStatus::Revoked => ReconciliationChange::RevokedReturned,
            $state->version > $entitlement->external_version => ReconciliationChange::Updated,
            $this->differs($entitlement, $state) => ReconciliationChange::Differs,
            $entitlement->missing_since !== null => ReconciliationChange::Restored,
            default => null,
        };
    }

    private function differs(CompanyEntitlement $entitlement, EntitlementState $state): bool
    {
        return $entitlement->status !== $state->status
            || $entitlement->starts_at->getTimestamp() !== $state->startsAt->getTimestamp()
            || $entitlement->ends_at?->getTimestamp() !== $state->endsAt?->getTimestamp();
    }

    /**
     * @param  Collection<string, CompanyEntitlement>  $local
     * @param  list<array{change: ReconciliationChange, companyId: int, subject: string, record: ?PracticeRecord, entitlement: ?CompanyEntitlement}>  $changes
     * @return Collection<string, CompanyEntitlement> copies that are never saved
     */
    private function afterwards(Collection $local, array $changes): Collection
    {
        $after = $local->all();

        foreach ($changes as $change) {
            if ($change['change'] === ReconciliationChange::Missing) {
                unset($after[$change['subject']]);
            } elseif (! $change['change']->isUnresolved() && $change['record']->entitlements !== []) {
                $state = $change['record']->entitlements[0];
                $after[$change['subject']] = (new CompanyEntitlement)->forceFill(['company_id' => $change['companyId'], 'status' => $state->status, 'starts_at' => $state->startsAt, 'ends_at' => $state->endsAt, 'missing_since' => null]);
            }
        }

        return new Collection($after);
    }

    /**
     * The same rule as CompanyEntitlement::effective(), for records that are not saved.
     *
     * @param  Collection<string, CompanyEntitlement>  $entitlements
     * @return Collection<int, true> by company ID
     */
    private function withAccess(Collection $entitlements): Collection
    {
        return $entitlements->filter(fn (CompanyEntitlement $entitlement): bool => $entitlement->status === EntitlementStatus::Active && $entitlement->missing_since === null
            && ! $entitlement->starts_at->isFuture() && ($entitlement->ends_at === null || $entitlement->ends_at->isFuture()))
            ->mapWithKeys(fn (CompanyEntitlement $entitlement): array => [$entitlement->company_id => true]);
    }

    private function key(MarketplacePartner $partner, string $practiceId): string
    {
        return $partner->value.'/'.$practiceId;
    }
}
