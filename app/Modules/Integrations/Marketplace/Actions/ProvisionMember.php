<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Models\User;
use App\Modules\Approvals\Actions\RequestAccessRole;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Enrollments\Actions\ApplyAssignmentRules;
use App\Modules\Enrollments\Actions\EnrollFromInvitation;
use App\Modules\Entitlements\Actions\SyncEntitlement;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Data\PracticeRecord;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningRefusal;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Exceptions\ProvisioningRefused;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Integrations\Marketplace\Services\MarketplaceClient;
use App\Modules\Roles\Actions\AppointFirstAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gives a verified person their account, practice and membership, all or nothing. It can safely run
 * again: a finished request is left alone and existing records are reused.
 */
class ProvisionMember
{
    public function __construct(
        private readonly MarketplaceClient $marketplace,
        private readonly SyncEntitlement $syncEntitlement,
        private readonly AppointFirstAdmin $appointFirstAdmin,
        private readonly RequestAccessRole $requestAccessRole,
        private readonly EnrollFromInvitation $enrollFromInvitation,
        private readonly ApplyAssignmentRules $assignmentRules,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws MarketplaceRequestFailed
     * @throws Throwable when it may work later; the request stays pending
     */
    public function handle(ProvisioningRequest $request): void
    {
        $request->refresh();

        if ($request->status !== ProvisioningStatus::Pending) {
            return;
        }

        $request->forceFill(['attempts' => $request->attempts + 1])->save();

        try {
            // Asked before the transaction: no lock is held while waiting for the network. The
            // sign-in claims say who the person is, never what their practice has paid for.
            $record = $this->marketplace->practice($request->partner, $request->external_practice_id)
                ?? throw new ProvisioningRefused(ProvisioningRefusal::UnknownPractice);

            try {
                DB::transaction(fn () => $this->provision($request, $record), attempts: 3);
            } catch (UniqueConstraintViolationException) {
                // The same person was being added to another practice at this very moment. Their
                // account exists now, so the second attempt finds it.
                DB::transaction(fn () => $this->provision($request, $record), attempts: 3);
            }
        } catch (ProvisioningRefused $e) {
            $request->refresh();

            if ($request->status === ProvisioningStatus::Pending) {
                $request->finish(ProvisioningStatus::Refused, $e->refusal);
            }
        } catch (Throwable $e) {
            $request->refresh();
            $request->forceFill(['last_error' => $e instanceof MarketplaceRequestFailed ? $e->failure->value : class_basename($e)])->save();

            throw $e;
        }
    }

    /** @throws ProvisioningRefused */
    private function provision(ProvisioningRequest $request, PracticeRecord $record): void
    {
        $company = $this->lockedCompany($record);
        $request = ProvisioningRequest::query()->with('trainingRole')->lockForUpdate()->findOrFail($request->id);

        if ($request->status !== ProvisioningStatus::Pending) {
            return;
        }

        if ($company->status !== CompanyStatus::Active) {
            throw new ProvisioningRefused(ProvisioningRefusal::PracticeSuspended);
        }

        $identity = MarketplaceIdentity::fromClaims($request->claims);
        [$user, $invitation] = $this->user($identity, $request, $company);

        // Locking reads: an ordinary read could still show the time before the lock was obtained.
        $member = CompanyMember::query()->where('company_id', $company->id)->where('user_id', $user->id)->lockForUpdate()->first();

        if ($member === null || ! $member->has_arrived) {
            // People who were only imported from Moodle have never signed in and do not count.
            if (CompanyMember::query()->where('company_id', $company->id)->where('has_arrived', true)->lockForUpdate()->first() === null) {
                $this->openForFirstMember($company, $record);
            } elseif ($member === null) {
                $invitation ??= $this->usableInvitation($request);
            }

            $member = $this->join($company, $user, $request, $identity, $member);

            // Someone whom their practice had suspended in Moodle stays suspended.
            if ($member->isActive() && ! $this->appointFirstAdmin->handle($member, $identity)) {
                $this->requestAccessRole->forNewMember($member, $identity, $request->trainingRole->key);
            }

            if ($invitation !== null) {
                $invitation->forceFill(['status' => InvitationStatus::Accepted, 'accepted_by_user_id' => $user->id, 'accepted_at' => now()])->save();
                $this->enrollFromInvitation->handle($member, $invitation);
            }

            $this->assignmentRules->forMember($member);
        }

        $request->forceFill(['user_id' => $user->id, 'company_id' => $company->id])->finish(ProvisioningStatus::Completed);

        // Earlier failures of the same person are settled now, and their details are no longer needed.
        ProvisioningRequest::query()
            ->where('external_user_id', $request->external_user_id)
            ->where('partner', $request->partner)
            ->where('external_practice_id', $request->external_practice_id)
            ->where('status', ProvisioningStatus::Failed)
            ->update(['status' => ProvisioningStatus::Completed, 'claims' => null, 'user_id' => $user->id, 'company_id' => $company->id]);
    }

    /** @throws ProvisioningRefused */
    private function openForFirstMember(Company $company, PracticeRecord $record): void
    {
        foreach ($record->entitlements as $entitlement) {
            $this->syncEntitlement->handle($company, $entitlement);
        }

        if ($company->entitlements()->effective()->doesntExist()) {
            throw new ProvisioningRefused(ProvisioningRefusal::NoPackage);
        }
    }

    /** @throws ProvisioningRefused */
    private function usableInvitation(ProvisioningRequest $request): Invitation
    {
        if ($request->invitation_id === null) {
            throw new ProvisioningRefused(ProvisioningRefusal::InvitationNeeded);
        }

        // Checked again under a lock: it can have been used or cancelled since the page was opened.
        $invitation = Invitation::query()->with('company')->lockForUpdate()->findOrFail($request->invitation_id);

        if (! $invitation->isUsable($request->created_at)
            || $invitation->company->partner !== $request->partner
            || $invitation->company->external_practice_id !== $request->external_practice_id
            || ! in_array($invitation->external_user_id, [null, $request->external_user_id], true)) {
            throw new ProvisioningRefused(ProvisioningRefusal::InvitationUnusable);
        }

        return $invitation;
    }

    /** Everyone who joins this company waits here for the one before them. */
    private function lockedCompany(PracticeRecord $record): Company
    {
        // Insert first: looking first would let two people both find nothing.
        $company = Company::query()->createOrFirst(
            ['partner' => $record->practice->partner, 'external_practice_id' => $record->practice->id],
            [
                'name' => $record->practice->name,
                'slug' => Str::limit(Str::slug($record->practice->name) ?: 'practice', 200, '').'-'.Str::lower(Str::random(8)),
                'state_code' => $record->practice->state,
                'state_source' => $record->practice->state === null ? null : 'marketplace',
            ],
        );

        if ($company->wasRecentlyCreated) {
            $this->audit->record(AuditAction::CompanyCreated, $company, $company->id, after: ['partner' => $company->partner->value, 'external_practice_id' => $company->external_practice_id]);
        }

        return Company::query()->lockForUpdate()->findOrFail($company->id);
    }

    /**
     * @return array{User, Invitation|null} with the invitation that proved who they are in the records from Moodle
     *
     * @throws ProvisioningRefused
     */
    private function user(MarketplaceIdentity $identity, ProvisioningRequest $request, Company $company): array
    {
        $external = ExternalIdentity::query()->with('user')
            ->where('provider', ExternalIdentity::MARKETPLACE)->where('external_user_id', $identity->subject)->first();

        if ($external !== null) {
            return $external->user->status === UserStatus::Active && $external->is_active && $external->lms_access ? [$external->user, null] : throw new ProvisioningRefused(ProvisioningRefusal::UserBlocked);
        }

        [$user, $invitation] = $this->importedUser($identity, $request, $company);
        $user ??= new User;
        $user->fill(['name' => $identity->name, 'email' => $identity->email])->save();
        $user->externalIdentities()->create([
            'provider' => ExternalIdentity::MARKETPLACE,
            'external_user_id' => $identity->subject,
            'external_email' => $identity->email,
            'last_authenticated_at' => now(),
        ]);

        return [$user, $invitation];
    }

    /**
     * Their account from Moodle, when Moodle did not know their Marketplace user ID. An email address
     * alone proves nothing: their practice must also have sent an invitation to it, which they opened.
     *
     * @return array{User|null, Invitation|null}
     *
     * @throws ProvisioningRefused
     */
    private function importedUser(MarketplaceIdentity $identity, ProvisioningRequest $request, Company $company): array
    {
        if ($request->invitation_id === null) {
            return [null, null];
        }

        $waiting = CompanyMember::query()->with('user')->where('company_id', $company->id)->where('has_arrived', false)
            ->whereHas('user', fn (Builder $user) => $user->where('email', $identity->email)->whereDoesntHave('externalIdentities'))->get();

        // Two accounts with one address: nobody can tell which it is.
        if ($waiting->count() !== 1) {
            return [null, null];
        }

        $invitation = $this->usableInvitation($request);

        return $invitation->email === $identity->email ? [$waiting->first()->user, $invitation] : [null, null];
    }

    private function join(Company $company, User $user, ProvisioningRequest $request, MarketplaceIdentity $identity, ?CompanyMember $imported): CompanyMember
    {
        $member = ($imported ?? new CompanyMember)->forceFill([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'training_role_id' => $request->training_role_id,
            'role_source' => $request->role_source,
            'partner_role_raw' => $identity->partnerRole,
            'has_arrived' => true,
            'joined_at' => $imported->joined_at ?? now(),
        ]);
        $member->save();
        $member->setRelation('user', $user);

        // They got in another way, for example by an invitation that crossed with their request.
        $company->joinRequests()->where('external_user_id', $request->external_user_id)->where('status', JoinRequestStatus::Open)
            ->update(['status' => JoinRequestStatus::Approved, 'decided_at' => now()]);

        $this->audit->record(AuditAction::MemberJoined, $member, $company->id, $user, after: [
            'training_role' => $request->trainingRole->key,
            'decided_by' => $request->role_source->value,
            'partner_role' => $identity->partnerRole,
            'invitation_id' => $request->invitation_id,
        ]);

        return $member;
    }
}
