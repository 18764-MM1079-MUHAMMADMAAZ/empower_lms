<?php

namespace App\Modules\Roles\Actions;

use App\Models\User;
use App\Modules\Identity\Models\ExternalIdentity;
use Illuminate\Validation\ValidationException;

/**
 * Gives an Empower staff member an LMS account before their first sign-in. The Marketplace user ID ties the two
 * together, never the email. Until the Marketplace confirms at sign-in that they are staff, the account can do nothing.
 */
class RegisterStaff
{
    /** @throws ValidationException when the email belongs to another account */
    public function handle(string $marketplaceUserId, string $name, string $email): User
    {
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Another LMS account already has this email.']);
        }

        $user = User::query()->create(['name' => $name, 'email' => $email]);
        $user->externalIdentities()->create(['provider' => ExternalIdentity::MARKETPLACE, 'external_user_id' => $marketplaceUserId, 'external_email' => $email]);

        return $user;
    }
}
