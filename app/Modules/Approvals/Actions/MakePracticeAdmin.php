<?php

namespace App\Modules\Approvals\Actions;

use App\Models\User;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Enums\AccessRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Gives the role by hand. If the person is waiting for it, that is the same as approving their request. */
class MakePracticeAdmin
{
    public function __construct(private readonly ChangeAccessRole $roles, private readonly DecideRoleRequest $decide) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(CompanyMember $member, User $by): void
    {
        if (! $member->isActive()) {
            throw ValidationException::withMessages(['request' => 'This person is suspended. Reactivate them first.']);
        }

        $request = RoleRequest::query()->where('company_member_id', $member->id)->where('role', AccessRole::CompanyAdmin->value)->where('status', RoleRequestStatus::Pending)->first();

        $request === null ? $this->roles->grant($member, AccessRole::CompanyAdmin, $by) : $this->decide->approve($request, $by);
    }
}
