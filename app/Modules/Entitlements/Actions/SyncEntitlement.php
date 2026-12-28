<?php

namespace App\Modules\Entitlements\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Entitlements\Data\EntitlementState;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\SyncResult;
use App\Modules\Entitlements\Exceptions\EntitlementBelongsToAnotherCompany;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores the state the Marketplace reports. Activating, renewing, suspending, expiring, restoring
 * and revoking are all this one operation. Late, repeated and out-of-order reports change nothing.
 * Memberships and training records are never touched: access is worked out from what is stored here.
 */
class SyncEntitlement
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws EntitlementBelongsToAnotherCompany */
    public function handle(Company $company, EntitlementState $state): SyncResult
    {
        return DB::transaction(function () use ($company, $state): SyncResult {
            // Two reports of a new entitlement wait for each other here.
            Company::query()->lockForUpdate()->findOrFail($company->id);

            $entitlement = CompanyEntitlement::query()->where('external_entitlement_id', $state->externalId)->lockForUpdate()->first()
                ?? (new CompanyEntitlement)->forceFill(['company_id' => $company->id, 'external_entitlement_id' => $state->externalId]);

            if ($entitlement->company_id !== $company->id) {
                throw new EntitlementBelongsToAnotherCompany("Entitlement {$state->externalId} belongs to company {$entitlement->company_id}, not {$company->id}.");
            }

            if ($entitlement->exists && $state->version <= $entitlement->external_version) {
                $entitlement->forceFill(['last_synced_at' => now()])->save();

                return SyncResult::AlreadyKnown;
            }

            if ($entitlement->exists && $entitlement->status === EntitlementStatus::Revoked && $state->status !== EntitlementStatus::Revoked) {
                return SyncResult::RefusedRevoked;
            }

            $before = $entitlement->exists ? $this->summary($entitlement) : null;

            $entitlement->forceFill([
                'external_order_id' => $state->orderId,
                'product' => $state->product,
                'access_scope' => $state->scope,
                'status' => $state->status,
                'starts_at' => $this->utc($state->startsAt),
                'ends_at' => $state->endsAt === null ? null : $this->utc($state->endsAt),
                'external_version' => $state->version,
                'last_synced_at' => now(),
            ])->save();

            $after = $this->summary($entitlement);

            if ($before !== $after) {
                $this->audit->record(AuditAction::EntitlementChanged, $entitlement, $company->id, before: $before, after: $after);
            }

            return SyncResult::Applied;
        });
    }

    /** Dates are stored without a time zone, so another zone has to be converted first. */
    private function utc(DateTimeInterface $date): Carbon
    {
        return Carbon::instance($date)->utc();
    }

    /** @return array<string, string|null> */
    private function summary(CompanyEntitlement $entitlement): array
    {
        return [
            'entitlement' => $entitlement->external_entitlement_id,
            'product' => $entitlement->product,
            'status' => $entitlement->status->value,
            'starts_at' => $entitlement->starts_at->toIso8601String(),
            'ends_at' => $entitlement->ends_at?->toIso8601String(),
        ];
    }
}
