<?php

namespace App\Modules\Companies\Actions;

use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\JoinRequest;
use App\Modules\Companies\Notifications\SomeoneAsksToJoin;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Models\TrainingRole;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Records that a confirmed but uninvited person wants to join. It gives no access by itself. */
class AskToJoin
{
    public function __construct(private readonly CompanyAccess $access, private readonly PlatformAccess $platform) {}

    public function handle(MarketplaceIdentity $identity, TrainingRoleKey $role): JoinRequest
    {
        return DB::transaction(function () use ($identity, $role): JoinRequest {
            $company = Company::query()
                ->where('partner', $identity->practice?->partner)->where('external_practice_id', $identity->practice?->id)
                ->where('status', CompanyStatus::Active)->has('members')
                ->lockForUpdate()->firstOrFail();
            $request = $company->joinRequests()->where('external_user_id', $identity->subject)->first();

            // Still waiting, or answered with no: asking again would only send more email.
            if ($request !== null && $request->status !== JoinRequestStatus::Approved) {
                return $request;
            }

            $request ??= new JoinRequest;
            $request->forceFill([
                'company_id' => $company->id,
                'external_user_id' => $identity->subject,
                'name' => $identity->name,
                'email' => $identity->email,
                'training_role_id' => TrainingRole::query()->where('key', $role)->sole()->id,
                'status' => JoinRequestStatus::Open,
                'requested_at' => now(),
                'decided_by' => null,
                'decided_at' => null,
            ])->save();

            $managers = $this->access->membersWith($company->id, CompanyPermission::ManageMembers);

            // A practice can be without a manager; then Empower decides.
            $managers->isNotEmpty()
                ? Notification::send($managers, new SomeoneAsksToJoin($company->name, 'company.invitations', $company->id))
                : Notification::send($this->platform->peopleWith(PlatformPermission::Setups), new SomeoneAsksToJoin($company->name, 'platform.setups'));

            return $request;
        });
    }
}
