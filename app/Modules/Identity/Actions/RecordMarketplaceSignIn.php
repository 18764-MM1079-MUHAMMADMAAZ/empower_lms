<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\SignInFailure;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\SignInFailed;
use App\Modules\Identity\Models\ExternalIdentity;
use Illuminate\Support\Facades\DB;

/**
 * Finds the user behind a verified identity by Marketplace user ID and copies over their current
 * name and email. Returns null for someone new, even when another user has the same email.
 */
class RecordMarketplaceSignIn
{
    /** @throws SignInFailed */
    public function handle(MarketplaceIdentity $identity): ?User
    {
        return DB::transaction(function () use ($identity): ?User {
            $external = ExternalIdentity::query()
                ->with('user')
                ->where('provider', ExternalIdentity::MARKETPLACE)
                ->where('external_user_id', $identity->subject)
                ->lockForUpdate()
                ->first();

            if ($external === null) {
                return null;
            }

            if ($external->user->status !== UserStatus::Active) {
                throw new SignInFailed(SignInFailure::Blocked);
            }

            $external->update(['external_email' => $identity->email, 'last_authenticated_at' => now()]);
            $external->user->fill(['name' => $identity->name, 'email' => $identity->email])
                ->forceFill(['last_login_at' => now()])
                ->save();

            return $external->user;
        });
    }
}
