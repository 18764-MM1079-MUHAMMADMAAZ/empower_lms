<?php

namespace App\Modules\Companies\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Companies\Models\JoinRequest;
use App\Modules\Companies\Notifications\InvitationToJoin;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates, resends and cancels invitations. No user exists until the person accepts. The caller authorizes. */
class InviteMember
{
    /** An address with a full domain. Without the second part "name@example" would pass. */
    public const string EMAIL_RULE = 'email:rfc,filter_unicode';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<int>  $courseIds  what the person is enrolled in when they join; the caller checked them
     *
     * @throws ValidationException
     */
    public function handle(Company $company, string $name, string $email, TrainingRoleKey $role, User $by, array $courseIds = [], ?int $batchId = null): Invitation
    {
        $email = Str::lower(trim($email));

        return DB::transaction(function () use ($company, $name, $email, $role, $by, $courseIds, $batchId): Invitation {
            Company::query()->lockForUpdate()->findOrFail($company->id);

            if ($company->members()->where('has_arrived', true)->whereHas('user', fn (Builder $user) => $user->where('email', $email))->exists()) {
                throw ValidationException::withMessages(['email' => 'This person is already in your practice.']);
            }

            if ($company->invitations()->where('status', InvitationStatus::Open)->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'This person already has an invitation. You can send it again below.']);
            }

            return $this->send($this->draft($company, trim($name), $email, TrainingRole::query()->where('key', $role)->sole()->id, $by), AuditAction::InvitationSent, $by, $courseIds, $batchId);
        });
    }

    /**
     * Answers a request to join. An invitation already on its way to that address becomes theirs.
     *
     * @throws ValidationException
     */
    public function answer(JoinRequest $request, User $by): Invitation
    {
        return DB::transaction(function () use ($request, $by): Invitation {
            $company = Company::query()->lockForUpdate()->findOrFail($request->company_id);
            $open = $company->invitations()->where('status', InvitationStatus::Open)->where('email', $request->email)->lockForUpdate()->first();

            if ($open?->external_user_id !== null && $open->external_user_id !== $request->external_user_id) {
                throw ValidationException::withMessages(['request' => 'Someone else with the same email address already has an invitation. Cancel that one first.']);
            }

            $invitation = $open ?? $this->draft($company, $request->name, $request->email, $request->training_role_id, $by);

            return $this->send($invitation->forceFill(['external_user_id' => $request->external_user_id]), $open === null ? AuditAction::InvitationSent : AuditAction::InvitationResent, $by);
        });
    }

    /**
     * Adds courses to an invitation that is still open and sends it again with all of its courses.
     *
     * @param  list<int>  $courseIds  the caller checked them
     */
    public function addCourses(Invitation $invitation, array $courseIds, int $batchId, User $by): void
    {
        DB::transaction(function () use ($invitation, $courseIds, $batchId, $by): void {
            $invitation = Invitation::query()->where('status', InvitationStatus::Open)->lockForUpdate()->findOrFail($invitation->id);
            $this->send($invitation, AuditAction::InvitationResent, $by, $courseIds, $batchId);
        });
    }

    /** Sends a new link; the old one stops working. */
    public function resend(Invitation $invitation, User $by): void
    {
        DB::transaction(function () use ($invitation, $by): void {
            $invitation = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if ($invitation->status !== InvitationStatus::Open) {
                return;
            }

            if ($invitation->last_sent_at->isAfter(now()->subMinutes(5))) {
                throw ValidationException::withMessages(['invitation' => 'This invitation was sent less than 5 minutes ago. Please wait before you send it again.']);
            }

            $this->send($invitation, AuditAction::InvitationResent, $by);
        });
    }

    public function cancel(Invitation $invitation, User $by): void
    {
        DB::transaction(function () use ($invitation, $by): void {
            $invitation = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if ($invitation->status === InvitationStatus::Open) {
                $invitation->forceFill(['status' => InvitationStatus::Cancelled])->save();
                $this->audit->record(AuditAction::InvitationCancelled, $invitation, $invitation->company_id, $by);
            }
        });
    }

    private function draft(Company $company, string $name, string $email, int $trainingRoleId, User $by): Invitation
    {
        return (new Invitation)->forceFill([
            'company_id' => $company->id,
            'name' => $name,
            'email' => $email,
            'training_role_id' => $trainingRoleId,
            'invited_by' => $by->id,
            'status' => InvitationStatus::Open,
        ]);
    }

    /** @param  list<int>  $courseIds */
    private function send(Invitation $invitation, AuditAction $action, User $by, array $courseIds = [], ?int $batchId = null): Invitation
    {
        $token = Str::random(64);
        $invitation->forceFill([
            'token_hash' => Invitation::hash($token),
            'last_sent_at' => now(),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ])->save();

        DB::table('invitation_courses')->insertOrIgnore(array_map(fn (int $courseId): array => [
            'company_id' => $invitation->company_id,
            'invitation_id' => $invitation->id,
            'course_id' => $courseId,
            'enrollment_batch_id' => $batchId,
            'created_at' => now(),
        ], $courseIds));

        $this->audit->record($action, $invitation, $invitation->company_id, $by);
        Notification::route('mail', $invitation->email)->notify(InvitationToJoin::for($invitation, $token));

        return $invitation;
    }
}
