<?php

namespace App\Modules\Roles\Services;

use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Roles\Enums\TrainingRoleKey;

/** The training role that talkEHR or CareCloud already decided, by the job they report. */
class PartnerTrainingRole
{
    /** Null when the partner sent no job, or one we do not know: the person chooses. */
    public function for(MarketplaceIdentity $identity): ?TrainingRoleKey
    {
        // CareCloud can send several jobs at once; the first one we know decides.
        foreach (explode(',', (string) $identity->partnerRole) as $job) {
            $role = match (mb_strtolower(trim($job))) {
                'admin', 'administrator' => TrainingRoleKey::Admin,
                'provider', 'other staff' => TrainingRoleKey::Provider,
                'n.p/p.a' => TrainingRoleKey::NursePractitioner,
                'office manager' => TrainingRoleKey::OfficeManager,
                default => null,
            };

            if ($role !== null) {
                return $role;
            }
        }

        return $identity->partnerIsAdmin === true ? TrainingRoleKey::Admin : null;
    }

    /** @return list<TrainingRoleKey> what someone may choose for themselves */
    public function choices(): array
    {
        return [TrainingRoleKey::Provider, TrainingRoleKey::NursePractitioner, TrainingRoleKey::OfficeManager];
    }
}
