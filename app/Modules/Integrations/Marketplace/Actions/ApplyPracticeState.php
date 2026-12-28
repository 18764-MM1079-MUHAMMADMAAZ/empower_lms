<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Jobs\ApplyCompanyRules;
use App\Modules\Entitlements\Actions\SyncEntitlement;
use App\Modules\Entitlements\Enums\SyncResult;
use App\Modules\Integrations\Marketplace\Data\PracticeRecord;
use Illuminate\Support\Facades\DB;

/**
 * Takes over what the Marketplace says about a practice that already uses the LMS. A practice that
 * does not gets everything with its first sign-in instead.
 */
class ApplyPracticeState
{
    public function __construct(private readonly SyncEntitlement $entitlements, private readonly AuditLogger $audit) {}

    /** @return bool false when the LMS does not have this practice */
    public function handle(PracticeRecord $record): bool
    {
        return DB::transaction(function () use ($record): bool {
            $company = Company::query()->where('partner', $record->practice->partner)->where('external_practice_id', $record->practice->id)->lockForUpdate()->first();

            if ($company === null) {
                return false;
            }

            $needsRules = $this->updateDetails($company, $record);

            foreach ($record->entitlements as $entitlement) {
                $needsRules = $this->entitlements->handle($company, $entitlement) === SyncResult::Applied || $needsRules;
            }

            if ($needsRules) {
                // A package that starts, or another state, can mean new courses.
                ApplyCompanyRules::dispatch($company->id);
            }

            return true;
        });
    }

    private function updateDetails(Company $company, PracticeRecord $record): bool
    {
        if ($record->version === null || $record->version <= $company->external_version) {
            return false;
        }

        $company->forceFill([
            'name' => $record->practice->name,
            'state_code' => $record->practice->state,
            'state_source' => $record->practice->state === null ? null : 'marketplace',
        ]);
        $changed = array_intersect_key($company->getDirty(), array_flip(['name', 'state_code']));

        if ($changed !== []) {
            $this->audit->record(AuditAction::CompanyChanged, $company, $company->id, before: array_intersect_key($company->getOriginal(), $changed), after: $changed);
        }

        $company->forceFill(['external_version' => $record->version])->save();

        return isset($changed['state_code']) || array_key_exists('state_code', $changed);
    }
}
