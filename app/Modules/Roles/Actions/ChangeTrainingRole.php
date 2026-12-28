<?php

namespace App\Modules\Roles\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Actions\ApplyAssignmentRules;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Models\TrainingRole;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** A manager corrects someone's training role. New courses follow from the rules; none is taken away. */
class ChangeTrainingRole
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly ApplyAssignmentRules $rules,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws AuthorizationException */
    public function handle(CompanyMember $member, TrainingRole $role, User $by): void
    {
        DB::transaction(function () use ($member, $role, $by): void {
            Company::query()->lockForUpdate()->findOrFail($member->company_id);
            $member = CompanyMember::query()->with('trainingRole')->lockForUpdate()->findOrFail($member->id);

            if (! $this->access->allows($by, $member->company_id, CompanyPermission::ManageMembers)) {
                throw new AuthorizationException('You cannot change this person.');
            }

            if ($member->training_role_id === $role->id) {
                return;
            }

            $before = $member->trainingRole->key;
            $member->forceFill(['training_role_id' => $role->id, 'role_source' => TrainingRoleSource::Manager])->save();
            $this->audit->record(AuditAction::TrainingRoleChanged, $member, $member->company_id, $by, ['training_role' => $before], ['training_role' => $role->key]);
            $this->rules->forMember($member);
        });
    }
}
