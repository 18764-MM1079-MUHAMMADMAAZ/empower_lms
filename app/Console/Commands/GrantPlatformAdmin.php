<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Actions\ChangePlatformAdmin;
use App\Modules\Roles\Actions\RegisterStaff;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The only way to make a Super Admin. In the LMS they can only be removed. */
#[Signature('lms:grant-platform-admin {marketplace-user-id : Their user ID in Empower Marketplace} {--name= : Needed if they have no LMS account} {--email= : Needed if they have no LMS account}')]
#[Description('Let an Empower staff member run the whole LMS')]
class GrantPlatformAdmin extends Command
{
    public function handle(ChangePlatformAdmin $platformAdmins, RegisterStaff $register): int
    {
        $externalId = trim((string) $this->argument('marketplace-user-id'));
        $name = trim((string) $this->option('name'));
        $email = strtolower(trim((string) $this->option('email')));

        $identity = ExternalIdentity::query()->with('user')
            ->where('provider', ExternalIdentity::MARKETPLACE)->where('external_user_id', $externalId)->first();

        if ($externalId === '' || ($identity === null && ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false))) {
            $this->components->error('They have no LMS account yet. Give their Marketplace user ID, --name and a valid --email.');

            return self::FAILURE;
        }

        try {
            $user = DB::transaction(function () use ($identity, $externalId, $name, $email, $platformAdmins, $register): User {
                $user = $identity?->user ?? $register->handle($externalId, $name, $email);
                $platformAdmins->grant($user);

                return $user;
            });
        } catch (ValidationException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$user->name} ({$user->email}) is a platform admin. It takes effect once the Marketplace confirms at sign-in that they are Empower staff.");

        return self::SUCCESS;
    }
}
