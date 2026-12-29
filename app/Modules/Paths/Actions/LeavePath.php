<?php

namespace App\Modules\Paths\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Paths\Models\PathMember;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Takes someone off a path. They keep the courses and may then take them in any order. */
class LeavePath
{
    public function __construct(private readonly CompanyAccess $access, private readonly AuditLogger $audit) {}

    /** @throws AuthorizationException */
    public function handle(PathMember $entry, User $by): void
    {
        DB::transaction(function () use ($entry, $by): void {
            Company::query()->lockForUpdate()->findOrFail($entry->company_id);

            if (! $this->access->allows($by, $entry->company_id, CompanyPermission::ManageEnrollments)) {
                throw new AuthorizationException('You cannot change this person.');
            }

            if (PathMember::query()->whereKey($entry->id)->delete() > 0) {
                $this->audit->record(AuditAction::PathLeft, $entry, $entry->company_id, $by, before: $entry->only(['learning_path_id', 'company_member_id']));
            }
        });
    }
}
